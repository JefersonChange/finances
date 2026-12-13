<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Database\Query\Builder;

/**
 * O QUE É: total aprovado por tipo de lançamento (e direção) no período.
 * POR QUE EXISTE: [Spec 10 RN-10] "para onde foi o dinheiro": salários × cursos × equipamentos.
 * QUEM USA: RelatorioController::totaisPorTipo, SnapshotPeriodo, (F6) MCP.
 * CONCEITOS:
 *   - Soma as PARTES (view partes_rateio), não o valor cheio do lançamento: com filtro de
 *     funcionário, o total é só a parte dele; sem filtro, a soma das partes é o valor cheio
 *     (o rateio soma 100%, I3).
 *   - `quantidade` conta lançamentos distintos (um lançamento rateado entre 3 conta 1 vez).
 * VEJA TAMBÉM: ConsultaBase.php.
 */
final class TotaisPorTipo
{
    /**
     * @return list<array{tipo_id: int, tipo: string, direcao: string, quantidade: int, total: string}>
     */
    public function executar(FiltroRelatorio $filtro, ?string $direcao = null): array
    {
        $linhas = ConsultaBase::partesAprovadas($filtro)
            ->when($direcao !== null, fn (Builder $q) => $q->where('t.direcao', $direcao))
            ->selectRaw('t.id AS tipo_id, t.nome AS tipo, t.direcao')
            ->selectRaw('count(DISTINCT l.id) AS quantidade')
            ->selectRaw('sum(p.valor_parte)::numeric(16, 2) AS total')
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
