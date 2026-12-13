<?php

declare(strict_types=1);

namespace App\Reports;

use App\Enums\StatusLancamento;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: pedaços de SQL repetidos pelos relatórios: "partes aprovadas no período" e a conversão
 *   do resultado do PDO para string.
 * POR QUE EXISTE: [Spec 10 RN-01, RN-03] todos os relatórios partem da MESMA base (só APROVADO,
 *   valor de cada funcionário pela view `partes_rateio`). Repetir esse WHERE em 5 classes seria
 *   convidar uma delas a esquecer o `status = APROVADO`.
 * QUEM USA: ResumoPorFuncionarioMes, EvolucaoFuncionario, RankingRoi, TotaisPorTipo, IndicadoresDashboard.
 * CONCEITOS:
 *   - [ADR 5] o SQL soma; o PHP só repassa. As somas saem como texto ("1234.56").
 *   - [Invariante I5] nunca float: `texto()` recusa converter número para float.
 * VEJA TAMBÉM: database/migrations/*_create_partes_rateio_view.php.
 */
final class ConsultaBase
{
    /**
     * Partes de rateio (p), lançamentos (l), tipos (t) e funcionários (f), já filtradas por status
     * APROVADO, período e (se houver) funcionário.
     */
    public static function partesAprovadas(FiltroRelatorio $filtro): Builder
    {
        $coluna = $filtro->coluna();

        return DB::table('partes_rateio as p')
            ->join('lancamentos as l', 'l.id', '=', 'p.lancamento_id')
            ->join('tipos_lancamento as t', 't.id', '=', 'l.tipo_id')
            ->join('funcionarios as f', 'f.id', '=', 'p.funcionario_id')
            ->where('l.status', StatusLancamento::Aprovado->value)
            ->whereBetween($coluna, [$filtro->deTexto(), $filtro->ateTexto()])
            ->when($filtro->funcionarioId !== null, fn (Builder $q) => $q->where('p.funcionario_id', $filtro->funcionarioId));
    }

    /**
     * Soma das partes de uma direção ("CUSTO" ou "RETORNO"), sempre com 2 casas.
     *
     * @param  'CUSTO'|'RETORNO'  $direcao
     * @param  literal-string  $valor
     * @return literal-string
     */
    public static function somaDirecao(string $direcao, string $valor = 'p.valor_parte'): string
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
            ->when($filtro->funcionarioId !== null, fn (Builder $q) => $q->whereExists(
                fn (Builder $r) => $r->from('rateios as r')->whereColumn('r.lancamento_id', 'l.id')->where('r.funcionario_id', $filtro->funcionarioId),
            ))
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
