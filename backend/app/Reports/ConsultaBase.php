<?php

declare(strict_types=1);

namespace App\Reports;

use App\Enums\StatusLancamento;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: pedaços de SQL repetidos pelos relatórios: "lançamentos aprovados no período" e a
 *   conversão do resultado do PDO para string.
 * POR QUE EXISTE: [Spec 10 RN-01, RN-03] todos os relatórios partem da MESMA base (só APROVADO,
 *   valor inteiro do lançamento para o item dele). Repetir esse WHERE em 5 classes seria convidar
 *   uma delas a esquecer o `status = APROVADO`.
 * QUEM USA: ResumoPorItemMes, EvolucaoItem, RankingRoi, TotaisPorTipo, IndicadoresDashboard.
 * CONCEITOS:
 *   - [ADR 5] o SQL soma; o PHP só repassa. As somas saem como texto ("1234.56").
 *   - [Invariante I5] nunca float: `texto()` recusa converter número para float.
 *   - [Decisão] ADR 12: antes havia rateio entre funcionários (view `partes_rateio`); agora cada
 *     lançamento pertence a UM item e conta inteiro para ele.
 */
final class ConsultaBase
{
    /**
     * Lançamentos (l), tipos (t) e itens (i), já filtrados por status APROVADO, período e (se
     * houver) item.
     */
    public static function lancamentosAprovados(FiltroRelatorio $filtro): Builder
    {
        $coluna = $filtro->coluna();

        return DB::table('lancamentos as l')
            ->join('tipos_lancamento as t', 't.id', '=', 'l.tipo_id')
            ->join('itens as i', 'i.id', '=', 'l.item_id')
            ->where('l.status', StatusLancamento::Aprovado->value)
            ->whereBetween($coluna, [$filtro->deTexto(), $filtro->ateTexto()])
            ->when($filtro->itemId !== null, fn (Builder $q) => $q->where('l.item_id', $filtro->itemId));
    }

    /**
     * Soma dos valores de uma direção ("CUSTO" ou "RETORNO"), sempre com 2 casas.
     *
     * @param  'CUSTO'|'RETORNO'  $direcao
     * @param  literal-string  $valor
     * @return literal-string
     */
    public static function somaDirecao(string $direcao, string $valor = 'l.valor'): string
    {
        // A direção é uma constante do enum, nunca entrada do usuário.
        return "COALESCE(sum(CASE WHEN t.direcao = '{$direcao}' THEN {$valor} ELSE 0.00 END), 0.00)::numeric(16, 2)";
    }

    /**
     * [RN-02] Quantos lançamentos aprovados do período (pela competência) ficaram de fora da
     * visão "por data de pagamento" por não terem data de pagamento. Na visão por competência é 0.
     */
    public static function semDataPagamento(FiltroRelatorio $filtro): int
    {
        if ($filtro->base !== FiltroRelatorio::BASE_PAGAMENTO) {
            return 0;
        }

        return DB::table('lancamentos as l')
            ->where('l.status', StatusLancamento::Aprovado->value)
            ->whereNull('l.data_pagamento')
            ->whereBetween('l.data_competencia', [$filtro->deTexto(), $filtro->ateTexto()])
            ->when($filtro->itemId !== null, fn (Builder $q) => $q->where('l.item_id', $filtro->itemId))
            ->count();
    }

    /** Valor do PDO (string, int ou null) → string. Float nunca chega aqui (I5). */
    public static function texto(mixed $valor): string
    {
        return match (true) {
            is_string($valor) => $valor,
            is_int($valor) => (string) $valor,
            default => '',
        };
    }

    public static function textoOuNulo(mixed $valor): ?string
    {
        return $valor === null ? null : self::texto($valor);
    }

    public static function inteiro(mixed $valor): int
    {
        return is_numeric($valor) ? (int) $valor : 0;
    }
}
