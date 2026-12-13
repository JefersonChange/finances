<?php

declare(strict_types=1);

namespace App\Reports;

use App\Enums\StatusLancamento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * O QUE É: a "fotografia" de um mês no momento do fechamento e a impressão digital (SHA-256) dela.
 * POR QUE EXISTE: [Spec 10 RN-13, RN-14] o fechamento grava o snapshot e o hash. Depois, qualquer
 *   um (o `invariantes:verificar`, um auditor) recalcula o snapshot a partir do banco e compara o
 *   hash: se for diferente, alguém mudou o passado por fora das regras.
 * QUEM USA: FecharPeriodo, VerificarInvariantes.
 * CONCEITOS:
 *   - Conteúdo: resumo por item (RN-07), ranking (RN-09), totais por tipo (RN-10) e a lista de
 *     lançamentos aprovados (id, item, tipo, valor). [Decisão] ADR 12: antes havia rateio por
 *     funcionário; a conversão para itens só roda sem mês fechado, então nenhum snapshot antigo
 *     precisa ser recalculado no formato novo.
 *   - [Decisão] [ADR 7](../../../docs/adr/0007-fechamento-e-ajustes.md): o snapshot guarda IDs e
 *     números, sem NOMES de item ou de tipo. Renomear "Cartão" para "Cartão Nubank" não muda o
 *     passado financeiro; se o nome entrasse no hash, um cadastro corrigido acusaria fraude.
 *   - JSON canônico: chaves em ordem alfabética (em todos os níveis), sem espaços, dinheiro como
 *     string. Duas máquinas produzem os MESMOS bytes → o mesmo hash.
 *   - As listas têm ORDER BY completo (com id no fim) para a ordem nunca variar. O ranking entra
 *     ordenado por item_id e sem `posicao`: o desempate da tela usa o nome, e um nome
 *     corrigido trocaria a ordem de dois empatados (o hash mudaria sem nada financeiro mudar).
 * VEJA TAMBÉM: app/Actions/Periodos/FecharPeriodo.php, app/Console/Commands/VerificarInvariantes.php.
 */
final class SnapshotPeriodo
{
    public function __construct(
        private readonly ResumoPorItemMes $resumo,
        private readonly RankingRoi $ranking,
        private readonly TotaisPorTipo $totais,
    ) {}

    /** @return array<string, mixed> */
    public function calcular(CarbonImmutable $competencia): array
    {
        $filtro = FiltroRelatorio::doMes($competencia);

        return [
            'competencia' => $filtro->de->format('Y-m'),
            'resumo' => array_map(self::semNome(...), $this->resumo->executar($filtro)),
            'ranking' => self::rankingPorId($this->ranking->executar($filtro)),
            'totais_por_tipo' => array_map(fn (array $l): array => array_diff_key($l, ['tipo' => true]), $this->totais->executar($filtro)),
            'lancamentos' => $this->lancamentos($filtro),
        ];
    }

    /**
     * JSON canônico do snapshot.
     *
     * @param  array<array-key, mixed>  $snapshot
     *
     * @throws JsonException
     */
    public static function canonico(array $snapshot): string
    {
        return json_encode(self::ordenar($snapshot), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param  array<array-key, mixed>  $snapshot */
    public static function hash(array $snapshot): string
    {
        return hash('sha256', self::canonico($snapshot));
    }

    /**
     * Ordena as chaves de todo objeto (array associativo), em todos os níveis. Listas mantêm a
     * ordem (ela já vem do ORDER BY).
     */
    private static function ordenar(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor;
        }

        if (! array_is_list($valor)) {
            ksort($valor, SORT_STRING);
        }

        return array_map(self::ordenar(...), $valor);
    }

    /**
     * @param  array<string, mixed>  $linha
     * @return array<string, mixed>
     */
    private static function semNome(array $linha): array
    {
        unset($linha['item']);

        return $linha;
    }

    /**
     * @param  list<array<string, mixed>>  $ranking
     * @return list<array<string, mixed>>
     */
    private static function rankingPorId(array $ranking): array
    {
        $linhas = array_map(function (array $l): array {
            unset($l['item'], $l['posicao']);

            return $l;
        }, $ranking);

        usort($linhas, fn (array $a, array $b): int => $a['item_id'] <=> $b['item_id']);

        return $linhas;
    }

    /** @return list<array{id: int, item_id: int, tipo_id: int, valor: string}> */
    private function lancamentos(FiltroRelatorio $filtro): array
    {
        $linhas = DB::table('lancamentos as l')
            ->where('l.status', StatusLancamento::Aprovado->value)
            ->whereBetween('l.data_competencia', [$filtro->deTexto(), $filtro->ateTexto()])
            ->orderBy('l.id')
            ->get(['l.id', 'l.item_id', 'l.tipo_id', 'l.valor']);

        return array_values($linhas->map(fn (object $l): array => [
            'id' => ConsultaBase::inteiro($l->id),
            'item_id' => ConsultaBase::inteiro($l->item_id),
            'tipo_id' => ConsultaBase::inteiro($l->tipo_id),
            'valor' => ConsultaBase::texto($l->valor),
        ])->all());
    }
}
