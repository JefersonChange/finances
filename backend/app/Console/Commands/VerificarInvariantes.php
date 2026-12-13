<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PeriodoFechado;
use App\Reports\SnapshotPeriodo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: `php artisan invariantes:verificar`. Roda uma consulta por invariante que dá para
 *   conferir olhando o banco, mostra OK/FALHOU e sai com código 1 se alguma falhar.
 * POR QUE EXISTE: [Spec 14 RN-08] as Actions e as constraints protegem as invariantes na
 *   ESCRITA. Este comando confere o RESULTADO: pega dado quebrado que entrou por um caminho que
 *   ninguém previu (SQL manual, migration com bug, restauração de backup). Roda no CI e na
 *   checagem antes de dizer "terminei" (CLAUDE.md).
 * QUEM USA: desenvolvedor, CI (.github/workflows/ci.yml), `make check`.
 * CONCEITOS:
 *   - Cada consulta devolve as linhas QUEBRADAS. Zero linhas = OK.
 *   - I7 (F5) não é uma consulta só: recalcula o snapshot de cada mês fechado
 *     (app/Reports/SnapshotPeriodo) e compara o SHA-256 com o gravado no fechamento.
 *   - Invariantes que não dá para ver no banco (I2, I8, I9, I10) são garantidas por testes; o
 *     comando as lista mesmo assim, para ninguém achar que foram esquecidas.
 *   - [Laravel] #[Signature]/#[Description]: nome e ajuda do comando como atributos PHP.
 * VEJA TAMBÉM: docs/specs/00-visao-geral.md (tabela de invariantes), tests/Feature/Invariantes/.
 */
#[Signature('invariantes:verificar')]
#[Description('Confere no banco as invariantes I1 a I10 (Spec 14 RN-08). Sai com código 1 se alguma falhar.')]
final class VerificarInvariantes extends Command
{
    public function handle(): int
    {
        $linhas = [];
        $falhou = false;

        foreach ($this->consultas() as $codigo => [$descricao, $sql]) {
            $quebrados = DB::select($sql);
            $quantidade = count($quebrados);
            $falhou = $falhou || $quantidade > 0;

            $linhas[] = [
                $codigo,
                $descricao,
                $quantidade === 0 ? '<fg=green>OK</>' : '<fg=red>FALHOU</>',
                (string) $quantidade,
            ];
        }

        // [Invariante I7] [Spec 10 RN-14] Recalcula o snapshot de cada mês fechado e compara o
        // hash. Fica fora de consultas() porque o snapshot é montado em PHP (JSON canônico).
        $meses = $this->mesesComHashDiferente();
        $falhou = $falhou || $meses !== [];
        $linhas[] = [
            'I7',
            'Mês fechado não mudou: o hash do snapshot recalculado bate com o gravado',
            $meses === [] ? '<fg=green>OK</>' : '<fg=red>FALHOU</> ('.implode(', ', $meses).')',
            (string) count($meses),
        ];

        foreach ($this->aindaNaoVerificaveis() as $codigo => $motivo) {
            $linhas[] = [$codigo, $motivo, '<fg=gray>—</>', '—'];
        }

        $this->table(['#', 'Invariante', 'Resultado', 'Linhas quebradas'], $linhas);

        if ($falhou) {
            $this->error('Alguma invariante falhou. Investigue as linhas quebradas antes de continuar.');

            return self::FAILURE;
        }

        $this->info('Todas as invariantes verificáveis no banco estão OK.');

        return self::SUCCESS;
    }

    /**
     * Código → [descrição, SQL que devolve as linhas QUEBRADAS].
     *
     * @return array<string, array{string, string}>
     */
    private function consultas(): array
    {
        return [
            'I1' => [
                'Todo lançamento APROVADO tem aprovado_por e aprovado_em',
                <<<'SQL'
                    SELECT id FROM lancamentos
                    WHERE status = 'APROVADO' AND (aprovado_por IS NULL OR aprovado_em IS NULL)
                SQL,
            ],
            'I3' => [
                'Todo lançamento pertence a exatamente um item existente',
                // O NOT NULL e a FK já garantem isto; a consulta pega uma FK desligada à mão ou um
                // backup restaurado sem constraints (ADR 12).
                <<<'SQL'
                    SELECT l.id FROM lancamentos l
                    LEFT JOIN itens i ON i.id = l.item_id
                    WHERE l.item_id IS NULL OR i.id IS NULL
                SQL,
            ],
            'I5' => [
                'Toda coluna de dinheiro (valor*) é NUMERIC, nunca float',
                // Olha o catálogo do Postgres: tabelas E views do schema atual.
                <<<'SQL'
                    SELECT table_name, column_name, data_type
                    FROM information_schema.columns
                    WHERE table_schema = current_schema()
                      AND column_name LIKE 'valor%'
                      AND data_type <> 'numeric'
                SQL,
            ],
            'I6' => [
                'Nenhum arquivo (sha256) nem nota (chave de acesso) aprovado duas vezes',
                <<<'SQL'
                    SELECT sha256 AS chave FROM documentos GROUP BY sha256 HAVING count(*) > 1
                    UNION ALL
                    SELECT chave_acesso FROM documentos
                    WHERE chave_acesso IS NOT NULL AND status = 'APROVADO'
                    GROUP BY chave_acesso HAVING count(*) > 1
                SQL,
            ],
        ];
    }

    /**
     * Meses fechados (AAAA-MM) cujo snapshot recalculado tem hash diferente do gravado.
     *
     * @return list<string>
     */
    private function mesesComHashDiferente(): array
    {
        $snapshot = app(SnapshotPeriodo::class);
        $diferentes = [];

        foreach (PeriodoFechado::query()->orderBy('competencia')->get() as $periodo) {
            if (SnapshotPeriodo::hash($snapshot->calcular($periodo->competencia)) !== $periodo->snapshot_hash) {
                $diferentes[] = $periodo->competencia->format('Y-m');
            }
        }

        return $diferentes;
    }

    /** @return array<string, string> */
    private function aindaNaoVerificaveis(): array
    {
        return [
            'I2' => 'Nenhuma tool MCP aprova: garantida por testes (tests/Feature/Mcp/SnapshotMcpTest.php, ToolsMcpTest.php)',
            'I4' => 'Retirada (era: aprovado tem rateio). O rateio saiu com o ADR 12',
            'I8' => 'Números do MCP vêm de SQL: garantida por teste (tests/Feature/Mcp/ToolsMcpTest.php, resumo_item)',
            'I9' => 'Nenhum CPF/CNPJ sai pelo MCP: garantida por snapshot (tests/Feature/Mcp/SnapshotMcpTest.php)',
            'I10' => 'ROI com investimento zero é null: garantida por teste (tests/Feature/Reports/RoiTest.php)',
        ];
    }
}
