<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Support\Facades\DB;

/**
 * O QUE É: funcionários ordenados pelo ROI do período inteiro (do maior para o menor).
 * POR QUE EXISTE: [Spec 10 RN-09] ranking do Dashboard (top 10) e da tela de Relatórios.
 * QUEM USA: RelatorioController::ranking, IndicadoresDashboard, SnapshotPeriodo, (F6) MCP.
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
     * @return list<array{posicao: int, funcionario_id: int, funcionario: string, investimento: string, retorno: string, saldo: string, roi: string|null}>
     */
    public function executar(FiltroRelatorio $filtro, ?int $limite = null): array
    {
        $somas = ConsultaBase::partesAprovadas($filtro)
            ->selectRaw('f.id AS funcionario_id, f.nome AS funcionario')
            ->selectRaw(ConsultaBase::somaDirecao('CUSTO').' AS investimento')
            ->selectRaw(ConsultaBase::somaDirecao('RETORNO').' AS retorno')
            ->groupBy('f.id', 'f.nome');

        $linhas = DB::query()->fromSub($somas, 's')
            ->select(['s.funcionario_id', 's.funcionario', 's.investimento', 's.retorno'])
            ->selectRaw('(s.retorno - s.investimento)::numeric(16, 2) AS saldo')
            ->selectRaw(Roi::expressao('s.retorno', 's.investimento').' AS roi')
            ->orderByRaw('roi DESC NULLS LAST, saldo DESC, s.funcionario ASC, s.funcionario_id ASC')
            ->when($limite !== null, fn ($q) => $q->limit((int) $limite))
            ->get();

        return array_values($linhas->values()->map(fn (object $l, int $i): array => [
            'posicao' => $i + 1,
            'funcionario_id' => ConsultaBase::inteiro($l->funcionario_id),
            'funcionario' => ConsultaBase::texto($l->funcionario),
            'investimento' => ConsultaBase::texto($l->investimento),
            'retorno' => ConsultaBase::texto($l->retorno),
            'saldo' => ConsultaBase::texto($l->saldo),
            'roi' => ConsultaBase::textoOuNulo($l->roi),
        ])->all());
    }
}
