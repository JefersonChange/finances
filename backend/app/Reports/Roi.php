<?php

declare(strict_types=1);

namespace App\Reports;

/**
 * O QUE É: a fórmula do ROI em SQL, escrita UMA vez e reaproveitada por todos os relatórios.
 * POR QUE EXISTE: [Invariante I10, Spec 10 RN-05, ADR 5]
 *   ROI = (retorno − investimento) ÷ investimento, arredondado a 4 casas.
 *   Sem investimento (0), o ROI é NULL (a tela mostra "—"), nunca erro de divisão por zero nem
 *   "infinito". Quem faz isso é o NULLIF(investimento, 0): divide por NULL → resultado NULL.
 * QUEM USA: relatórios da F5 (ResumoPorFuncionarioMes, RankingRoi...) e tests/Feature/Reports/RoiTest.php.
 * EXEMPLO: investimento 1000.00 e retorno 1250.00 → 0.2500 (25%). Investimento 0 → NULL.
 * CONCEITOS:
 *   - Recebe EXPRESSÕES SQL (nomes de colunas ou subconsultas), não valores do usuário.
 *     Nunca passe texto digitado por alguém para cá (seria injeção de SQL).
 */
final class Roi
{
    /**
     * @param  literal-string  $retorno
     * @param  literal-string  $investimento
     * @return literal-string
     */
    public static function expressao(string $retorno, string $investimento): string
    {
        return "round(({$retorno} - {$investimento}) / NULLIF({$investimento}, 0), 4)";
    }
}
