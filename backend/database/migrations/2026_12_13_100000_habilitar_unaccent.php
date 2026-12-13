<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * O QUE É: habilita a extensão `unaccent` do Postgres e cria `f_unaccent()`, uma versão
 *   IMUTÁVEL dela.
 * POR QUE EXISTE: [Spec 02 RN-07] buscar "joao" precisa achar "João".
 * CONCEITOS:
 *   - Extensão: módulo opcional do Postgres. `unaccent` remove acentos ("ã" → "a").
 *   - Por que um wrapper: o Postgres só aceita em índices funções marcadas IMMUTABLE (mesma
 *     entrada → sempre a mesma saída). A `unaccent()` original é STABLE porque o dicionário
 *     poderia mudar; fixando o dicionário, a função vira imutável e pode ser indexada.
 * VEJA TAMBÉM: 2026_12_13_100100_create_funcionarios_table.php (índice que usa f_unaccent).
 */
return new class extends Migration
{
    public function up(): void
    {
        // `unaccent` é uma extensão "trusted" desde o Postgres 13: o dono do banco pode criá-la.
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION f_unaccent(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $$
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS f_unaccent(text)');
        DB::statement('DROP EXTENSION IF EXISTS unaccent');
    }
};
