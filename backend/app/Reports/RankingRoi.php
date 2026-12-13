<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Support\Facades\DB;

/**
 * O QUE É: itens ordenados pelo ROI do período inteiro (do maior para o menor).
 * POR QUE EXISTE: [Spec 10 RN-09] ranking do Dashboard (top 10) e da tela de Relatórios.
 * QUEM USA: RelatorioController::ranking, IndicadoresDashboard, SnapshotPeriodo, tools MCP `ranking_roi` e
 *   `resumo_item` (esta filtrada por um item: dá os totais do item no período).
 * CONCEITOS:
 *   - ROI null (sem investimento) vai para o FIM (`NULLS LAST`): "sem investimento" não é o
 *     melhor nem o pior retorno, é outra coisa.
 *   - Empate de ROI: maior saldo primeiro; depois nome e id, para a ordem ser sempre a mesma
 *     (o snapshot do fechamento depende disso para o hash ser reprodutível, RN-14).
 * VEJA TAMBÉM: Roi.php.
 */
final class RankingRoi
{
    /**
     * @return list<array{posicao: int, item_id: int, item: string, investimento: string, retorno: string, saldo: string, roi: string|null}>
     */
    public function executar(FiltroRelatorio $filtro, ?int $limite = null): array
    {
        $somas = ConsultaBase::lancamentosAprovados($filtro)
            ->selectRaw('i.id AS item_id, i.nome AS item')
            ->selectRaw(ConsultaBase::somaDirecao('CUSTO').' AS investimento')
            ->selectRaw(ConsultaBase::somaDirecao('RETORNO').' AS retorno')
            ->groupBy('i.id', 'i.nome');

        $linhas = DB::query()->fromSub($somas, 's')
            ->select(['s.item_id', 's.item', 's.investimento', 's.retorno'])
            ->selectRaw('(s.retorno - s.investimento)::numeric(16, 2) AS saldo')
            ->selectRaw(Roi::expressao('s.retorno', 's.investimento').' AS roi')
            ->orderByRaw('roi DESC NULLS LAST, saldo DESC, s.item ASC, s.item_id ASC')
            ->when($limite !== null, fn ($q) => $q->limit((int) $limite))
            ->get();

        return array_values($linhas->values()->map(fn (object $l, int $i): array => [
            'posicao' => $i + 1,
            'item_id' => ConsultaBase::inteiro($l->item_id),
            'item' => ConsultaBase::texto($l->item),
            'investimento' => ConsultaBase::texto($l->investimento),
            'retorno' => ConsultaBase::texto($l->retorno),
            'saldo' => ConsultaBase::texto($l->saldo),
            'roi' => ConsultaBase::textoOuNulo($l->roi),
        ])->all());
    }
}
