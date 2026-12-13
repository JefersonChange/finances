<?php

declare(strict_types=1);

namespace App\Console\Commands;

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
                'A soma dos percentuais do rateio de cada lançamento é 100',
                <<<'SQL'
                    SELECT lancamento_id FROM rateios
                    GROUP BY lancamento_id
                    HAVING SUM(percentual) <> 100
                SQL,
            ],
            'I4' => [
                'Todo lançamento APROVADO tem ao menos uma linha de rateio',
                <<<'SQL'
                    SELECT l.id FROM lancamentos l
                    WHERE l.status = 'APROVADO'
                      AND NOT EXISTS (SELECT 1 FROM rateios r WHERE r.lancamento_id = l.id)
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
        ];
    }

    /** @return array<string, string> */
    private function aindaNaoVerificaveis(): array
    {
        return [
            'I2' => 'Nenhuma tool MCP aprova: garantida por testes (F6)',
            'I6' => 'Documento duplicado não entra duas vezes: consulta entra na F3 (tabela documentos)',
            'I7' => 'Mês fechado não muda: consulta do hash dos snapshots entra na F5',
            'I8' => 'Números do MCP vêm de SQL: garantida por testes (F6)',
            'I9' => 'Nenhum CPF/CNPJ sai pelo MCP: garantida por testes (F6)',
            'I10' => 'ROI com investimento zero é null: garantida por teste (tests/Feature/Reports/RoiTest.php)',
        ];
    }
}
