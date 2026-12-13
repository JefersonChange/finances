<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Database\Query\Builder;

/**
 * O QUE É: total aprovado por tipo de lançamento (e direção) no período.
 * POR QUE EXISTE: [Spec 10 RN-10] "para onde foi o dinheiro": mensalidades × anuidades × manutenção.
 * QUEM USA: RelatorioController::totaisPorTipo, SnapshotPeriodo, (F6) MCP.
 * CONCEITOS:
 *   - Soma o valor inteiro de cada lançamento (ADR 12: sem rateio); com filtro de item, só os
 *     lançamentos dele.
 *   - `quantidade` conta lançamentos.
 * VEJA TAMBÉM: ConsultaBase.php.
 */
final class TotaisPorTipo
{
    /**
     * @return list<array{tipo_id: int, tipo: string, direcao: string, quantidade: int, total: string}>
     */
    public function executar(FiltroRelatorio $filtro, ?string $direcao = null): array
    {
        $linhas = ConsultaBase::lancamentosAprovados($filtro)
            ->when($direcao !== null, fn (Builder $q) => $q->where('t.direcao', $direcao))
            ->selectRaw('t.id AS tipo_id, t.nome AS tipo, t.direcao')
            ->selectRaw('count(l.id) AS quantidade')
            ->selectRaw('sum(l.valor)::numeric(16, 2) AS total')
            ->groupBy('t.id', 't.nome', 't.direcao')
            ->orderBy('t.direcao')
            ->orderByDesc('total')
            ->orderBy('t.id')
            ->get();

        return array_values($linhas->map(fn (object $l): array => [
            'tipo_id' => ConsultaBase::inteiro($l->tipo_id),
            'tipo' => ConsultaBase::texto($l->tipo),
            'direcao' => ConsultaBase::texto($l->direcao),
            'quantidade' => ConsultaBase::inteiro($l->quantidade),
            'total' => ConsultaBase::texto($l->total),
        ])->all());
    }
}
