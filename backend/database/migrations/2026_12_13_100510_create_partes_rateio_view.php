<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * O QUE É: a view `partes_rateio`: quanto, em reais, cada funcionário recebe de cada lançamento.
 * POR QUE EXISTE: [Spec 04 RN-11] valor × percentual ÷ 100, arredondado a centavos, com a sobra
 *   do arredondamento indo para a linha de MAIOR percentual (empate: menor funcionario_id).
 *   Assim, a soma das partes é sempre igual ao valor do lançamento.
 *   [Decisão] A regra mora no SQL, num lugar só (ADR 5): telas, relatórios (F5) e MCP (F6) leem
 *   esta view, em vez de cada um recalcular do seu jeito.
 * EXEMPLO: R$ 100,00 em 33,34% / 33,33% / 33,33% → 33,34 + 33,33 + 33,33 = 100,00.
 *          R$ 10,00 em 33,34% / 33,33% / 33,33% → 3,33 + 3,33 + 3,33 = 9,99 → a sobra de 0,01
 *          vai para a linha de 33,34% → 3,34 + 3,33 + 3,33 = 10,00.
 * CONCEITOS:
 *   - View: uma consulta salva com nome; é lida como se fosse tabela, mas não guarda dados.
 *   - Window function (`OVER (PARTITION BY ...)`): calcula algo "por grupo" sem juntar as linhas;
 *     aqui, a soma das partes de cada lançamento e a ordem das linhas dentro dele.
 *   - round() com NUMERIC é exato (sem float). Para valores negativos (ajuste) também funciona.
 * VEJA TAMBÉM: app/Models/ParteRateio.php, tests/Feature/Lancamentos/PartesRateioTest.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW partes_rateio AS
            WITH base AS (
                SELECT
                    r.lancamento_id,
                    r.funcionario_id,
                    r.percentual,
                    l.valor,
                    round(l.valor * r.percentual / 100, 2) AS parte_arredondada,
                    row_number() OVER (
                        PARTITION BY r.lancamento_id
                        ORDER BY r.percentual DESC, r.funcionario_id ASC
                    ) AS ordem
                FROM rateios r
                JOIN lancamentos l ON l.id = r.lancamento_id
            )
            SELECT
                lancamento_id,
                funcionario_id,
                percentual,
                (parte_arredondada + CASE
                    WHEN ordem = 1 THEN valor - sum(parte_arredondada) OVER (PARTITION BY lancamento_id)
                    ELSE 0
                END)::numeric(14, 2) AS valor_parte
            FROM base
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW partes_rateio IS
            'Spec 04 RN-11: valor de cada funcionário em cada lançamento; a sobra de centavos vai para a maior parte.'
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS partes_rateio');
    }
};
