<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Support\Facades\DB;

/**
 * O QUE É: investimento, retorno, saldo e ROI de cada funcionário em cada mês do período.
 * POR QUE EXISTE: [Spec 10 RN-07] tabela principal da tela de Relatórios, do CSV e do snapshot do
 *   fechamento.
 * QUEM USA: RelatorioController::resumo, SnapshotPeriodo, (F6) tool MCP de resumo.
 * CONCEITOS:
 *   - [Spec 10 RN-03] o valor de cada funcionário é a parte dele (view `partes_rateio`).
 *   - [Spec 10 RN-04] investimento = Σ partes CUSTO; retorno = Σ partes RETORNO; saldo = R − I.
 *   - [Invariante I10] ROI pela fórmula única de `Roi::expressao()` (NULLIF: investimento 0 → null).
 *   - O SQL tem dois níveis: o de dentro soma por funcionário e mês; o de fora calcula saldo e ROI
 *     a partir das somas (assim a fórmula do ROI aparece uma vez só).
 * VEJA TAMBÉM: Roi.php, ConsultaBase.php.
 */
final class ResumoPorFuncionarioMes
{
    /**
     * @return list<array{funcionario_id: int, funcionario: string, mes: string, investimento: string, retorno: string, saldo: string, roi: string|null}>
     */
    public function executar(FiltroRelatorio $filtro): array
    {
        $coluna = $filtro->coluna();

        $somas = ConsultaBase::partesAprovadas($filtro)
            ->selectRaw("f.id AS funcionario_id, f.nome AS funcionario, to_char(date_trunc('month', {$coluna}), 'YYYY-MM') AS mes")
            ->selectRaw(ConsultaBase::somaDirecao('CUSTO').' AS investimento')
            ->selectRaw(ConsultaBase::somaDirecao('RETORNO').' AS retorno')
            ->groupBy('f.id', 'f.nome', 'mes');

        $linhas = DB::query()->fromSub($somas, 's')
            ->select(['s.funcionario_id', 's.funcionario', 's.mes', 's.investimento', 's.retorno'])
            ->selectRaw('(s.retorno - s.investimento)::numeric(16, 2) AS saldo')
            ->selectRaw(Roi::expressao('s.retorno', 's.investimento').' AS roi')
            ->orderBy('s.mes')
            ->orderBy('s.funcionario')
            ->orderBy('s.funcionario_id')
            ->get();

        return array_values($linhas->map(fn (object $l): array => [
            'funcionario_id' => ConsultaBase::inteiro($l->funcionario_id),
            'funcionario' => ConsultaBase::texto($l->funcionario),
            'mes' => ConsultaBase::texto($l->mes),
            'investimento' => ConsultaBase::texto($l->investimento),
            'retorno' => ConsultaBase::texto($l->retorno),
            'saldo' => ConsultaBase::texto($l->saldo),
            'roi' => ConsultaBase::textoOuNulo($l->roi),
        ])->all());
    }
}
