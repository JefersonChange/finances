<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Support\Facades\DB;

/**
 * O QUE É: investimento, retorno, saldo e ROI de cada item em cada mês do período.
 * POR QUE EXISTE: [Spec 10 RN-07] tabela principal da tela de Relatórios, do CSV e do snapshot do
 *   fechamento.
 * QUEM USA: RelatorioController::resumo, SnapshotPeriodo; o teste da tool MCP `resumo_item` confere
 *   que os totais dela batem com a soma destes meses (I8).
 * CONCEITOS:
 *   - [Spec 10 RN-03] o lançamento conta inteiro para o item dele (ADR 12: sem rateio).
 *   - [Spec 10 RN-04] investimento = Σ valores CUSTO; retorno = Σ valores RETORNO; saldo = R − I.
 *   - [Invariante I10] ROI pela fórmula única de `Roi::expressao()` (NULLIF: investimento 0 → null).
 *   - O SQL tem dois níveis: o de dentro soma por item e mês; o de fora calcula saldo e ROI
 *     a partir das somas (assim a fórmula do ROI aparece uma vez só).
 * VEJA TAMBÉM: Roi.php, ConsultaBase.php.
 */
final class ResumoPorItemMes
{
    /**
     * @return list<array{item_id: int, item: string, mes: string, investimento: string, retorno: string, saldo: string, roi: string|null}>
     */
    public function executar(FiltroRelatorio $filtro): array
    {
        $coluna = $filtro->coluna();

        $somas = ConsultaBase::lancamentosAprovados($filtro)
            ->selectRaw("i.id AS item_id, i.nome AS item, to_char(date_trunc('month', {$coluna}), 'YYYY-MM') AS mes")
            ->selectRaw(ConsultaBase::somaDirecao('CUSTO').' AS investimento')
            ->selectRaw(ConsultaBase::somaDirecao('RETORNO').' AS retorno')
            ->groupBy('i.id', 'i.nome', 'mes');

        $linhas = DB::query()->fromSub($somas, 's')
            ->select(['s.item_id', 's.item', 's.mes', 's.investimento', 's.retorno'])
            ->selectRaw('(s.retorno - s.investimento)::numeric(16, 2) AS saldo')
            ->selectRaw(Roi::expressao('s.retorno', 's.investimento').' AS roi')
            ->orderBy('s.mes')
            ->orderBy('s.item')
            ->orderBy('s.item_id')
            ->get();

        return array_values($linhas->map(fn (object $l): array => [
            'item_id' => ConsultaBase::inteiro($l->item_id),
            'item' => ConsultaBase::texto($l->item),
            'mes' => ConsultaBase::texto($l->mes),
            'investimento' => ConsultaBase::texto($l->investimento),
            'retorno' => ConsultaBase::texto($l->retorno),
            'saldo' => ConsultaBase::texto($l->saldo),
            'roi' => ConsultaBase::textoOuNulo($l->roi),
        ])->all());
    }
}
