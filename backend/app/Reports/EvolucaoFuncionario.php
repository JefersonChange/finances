<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Support\Facades\DB;

/**
 * O QUE É: a série mensal (investimento, retorno, saldo, ROI) de um funcionário, com TODOS os meses
 *   do período, inclusive os sem movimento (valores zero, ROI null).
 * POR QUE EXISTE: [Spec 10 RN-08] o gráfico de evolução do Dashboard e da ficha do funcionário. Um
 *   gráfico sem os meses vazios mentiria sobre o ritmo (pularia de março para junho).
 * QUEM USA: RelatorioController::evolucao, (F6) tool MCP de evolução.
 * CONCEITOS:
 *   - `generate_series(de, ate, '1 month')` cria uma linha por mês; o LEFT JOIN com as somas deixa
 *     os meses sem lançamento com NULL, que o COALESCE vira 0.00.
 *   - Sempre por competência (RN-02 é para o resumo; a evolução segue o padrão).
 * VEJA TAMBÉM: ResumoPorFuncionarioMes.php.
 */
final class EvolucaoFuncionario
{
    /**
     * @return list<array{mes: string, investimento: string, retorno: string, saldo: string, roi: string|null}>
     */
    public function executar(int $funcionarioId, FiltroRelatorio $filtro): array
    {
        $filtro = new FiltroRelatorio($filtro->de, $filtro->ate, FiltroRelatorio::BASE_COMPETENCIA, $funcionarioId);

        $somas = ConsultaBase::partesAprovadas($filtro)
            ->selectRaw("date_trunc('month', l.data_competencia)::date AS mes")
            ->selectRaw(ConsultaBase::somaDirecao('CUSTO').' AS investimento')
            ->selectRaw(ConsultaBase::somaDirecao('RETORNO').' AS retorno')
            ->groupBy('mes');

        $linhas = DB::query()
            ->fromRaw('generate_series(?::date, ?::date, interval \'1 month\') AS m(mes)', [$filtro->deTexto(), $filtro->ateTexto()])
            ->leftJoinSub($somas, 's', 's.mes', '=', DB::raw('m.mes::date'))
            ->selectRaw("to_char(m.mes, 'YYYY-MM') AS mes")
            ->selectRaw('COALESCE(s.investimento, 0.00)::numeric(16, 2) AS investimento')
            ->selectRaw('COALESCE(s.retorno, 0.00)::numeric(16, 2) AS retorno')
            ->selectRaw('(COALESCE(s.retorno, 0.00) - COALESCE(s.investimento, 0.00))::numeric(16, 2) AS saldo')
            ->selectRaw(Roi::expressao('COALESCE(s.retorno, 0.00)', 'COALESCE(s.investimento, 0.00)').' AS roi')
            ->orderBy('m.mes')
            ->get();

        return array_values($linhas->map(fn (object $l): array => [
            'mes' => ConsultaBase::texto($l->mes),
            'investimento' => ConsultaBase::texto($l->investimento),
            'retorno' => ConsultaBase::texto($l->retorno),
            'saldo' => ConsultaBase::texto($l->saldo),
            'roi' => ConsultaBase::textoOuNulo($l->roi),
        ])->all());
    }
}
