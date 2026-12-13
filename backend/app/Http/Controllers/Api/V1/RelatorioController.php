<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Relatorios\FiltroRelatorioRequest;
use App\Models\Funcionario;
use App\Models\PeriodoFechado;
use App\Reports\ConsultaBase;
use App\Reports\EvolucaoFuncionario;
use App\Reports\FiltroRelatorio;
use App\Reports\IndicadoresDashboard;
use App\Reports\RankingRoi;
use App\Reports\ResumoPorFuncionarioMes;
use App\Reports\TotaisPorTipo;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * O QUE É: rotas de leitura dos relatórios e do Dashboard (JSON ou CSV).
 * POR QUE EXISTE: [Spec 10 seção 7]. Controller fino: valida o filtro, chama a consulta de
 *   app/Reports e devolve. Nenhum número é calculado aqui (ADR 5).
 * QUEM USA: telas Dashboard e Relatórios do Vue; o CSV é baixado pelo navegador.
 * CONCEITOS:
 *   - `meta` acompanha o JSON: período, base ("Por competência"/"Por data de pagamento") e
 *     quantos ficaram de fora na base de pagamento (RN-02).
 * VEJA TAMBÉM: app/Reports/README.md, app/Support/Csv.php.
 */
final class RelatorioController extends Controller
{
    /** GET /relatorios/resumo?de=&ate=&funcionario_id=&base=&formato= */
    public function resumo(FiltroRelatorioRequest $request, ResumoPorFuncionarioMes $relatorio): JsonResponse|Response
    {
        $filtro = $request->filtro();
        $linhas = $relatorio->executar($filtro);

        if ($request->querCsv()) {
            return Csv::resposta(
                "resumo-{$filtro->de->format('Y-m')}-a-{$filtro->ate->format('Y-m')}.csv",
                ['Mês', 'Funcionário', 'Investimento', 'Retorno', 'Saldo', 'ROI'],
                array_map(fn (array $l): array => [
                    Csv::data($l['mes']), $l['funcionario'], Csv::decimal($l['investimento']),
                    Csv::decimal($l['retorno']), Csv::decimal($l['saldo']), Csv::decimal($l['roi']),
                ], $linhas),
            );
        }

        return response()->json(['data' => $linhas, 'meta' => $this->meta($filtro)]);
    }

    /** GET /relatorios/evolucao/{funcionario}?de=&ate=&formato= */
    public function evolucao(FiltroRelatorioRequest $request, Funcionario $funcionario, EvolucaoFuncionario $relatorio): JsonResponse|Response
    {
        Gate::authorize('view', $funcionario);

        $filtro = $request->filtro($funcionario->id);
        $linhas = $relatorio->executar($funcionario->id, $filtro);

        if ($request->querCsv()) {
            return Csv::resposta(
                "evolucao-{$funcionario->id}.csv",
                ['Mês', 'Investimento', 'Retorno', 'Saldo', 'ROI'],
                array_map(fn (array $l): array => [
                    Csv::data($l['mes']), Csv::decimal($l['investimento']), Csv::decimal($l['retorno']),
                    Csv::decimal($l['saldo']), Csv::decimal($l['roi']),
                ], $linhas),
            );
        }

        return response()->json([
            'data' => $linhas,
            'meta' => [...$this->meta($filtro), 'funcionario' => ['id' => $funcionario->id, 'nome' => $funcionario->nome]],
        ]);
    }

    /** GET /relatorios/ranking?de=&ate=&formato= */
    public function ranking(FiltroRelatorioRequest $request, RankingRoi $relatorio): JsonResponse|Response
    {
        $filtro = $request->filtro();
        $linhas = $relatorio->executar($filtro);

        if ($request->querCsv()) {
            return Csv::resposta(
                "ranking-roi-{$filtro->de->format('Y-m')}-a-{$filtro->ate->format('Y-m')}.csv",
                ['Posição', 'Funcionário', 'Investimento', 'Retorno', 'Saldo', 'ROI'],
                array_map(fn (array $l): array => [
                    $l['posicao'], $l['funcionario'], Csv::decimal($l['investimento']),
                    Csv::decimal($l['retorno']), Csv::decimal($l['saldo']), Csv::decimal($l['roi']),
                ], $linhas),
            );
        }

        return response()->json(['data' => $linhas, 'meta' => $this->meta($filtro)]);
    }

    /** GET /relatorios/totais-por-tipo?de=&ate=&direcao=&formato= */
    public function totaisPorTipo(FiltroRelatorioRequest $request, TotaisPorTipo $relatorio): JsonResponse|Response
    {
        $filtro = $request->filtro();
        $linhas = $relatorio->executar($filtro, $request->direcao());

        if ($request->querCsv()) {
            return Csv::resposta(
                "totais-por-tipo-{$filtro->de->format('Y-m')}-a-{$filtro->ate->format('Y-m')}.csv",
                ['Tipo', 'Direção', 'Quantidade', 'Total'],
                array_map(fn (array $l): array => [$l['tipo'], $l['direcao'], $l['quantidade'], Csv::decimal($l['total'])], $linhas),
            );
        }

        return response()->json(['data' => $linhas, 'meta' => $this->meta($filtro)]);
    }

    /** GET /dashboard?mes=AAAA-MM */
    public function dashboard(Request $request, IndicadoresDashboard $indicadores): JsonResponse
    {
        $validado = $request->validate(['mes' => ['nullable', 'date_format:Y-m']]);
        $texto = is_string($validado['mes'] ?? null) ? $validado['mes'] : null;
        $mes = ($texto !== null ? CarbonImmutable::createFromFormat('!Y-m', $texto) : null) ?: CarbonImmutable::now()->startOfMonth();

        return response()->json(['data' => $indicadores->executar($mes)]);
    }

    /** @return array<string, mixed> */
    private function meta(FiltroRelatorio $filtro): array
    {
        return [
            'de' => $filtro->de->format('Y-m'),
            'ate' => $filtro->ate->format('Y-m'),
            'base' => $filtro->base,
            'base_descricao' => $filtro->base === FiltroRelatorio::BASE_PAGAMENTO ? 'Por data de pagamento' : 'Por competência',
            'sem_data_pagamento' => ConsultaBase::semDataPagamento($filtro),
            'meses_fechados' => PeriodoFechado::query()
                ->whereBetween('competencia', [$filtro->deTexto(), $filtro->ateTexto()])
                ->orderBy('competencia')
                ->get()
                ->map(fn (PeriodoFechado $p): array => ['competencia' => $p->competencia->format('Y-m'), 'snapshot_hash' => $p->snapshot_hash])
                ->all(),
        ];
    }
}
