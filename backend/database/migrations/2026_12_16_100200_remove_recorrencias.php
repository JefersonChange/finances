<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: remove lançamentos recorrentes do banco.
 * POR QUE EXISTE: recorrência saiu do produto (pedido do usuário). Rascunhos já gerados
 *   viram origem FORM para não sumir o histórico; a tabela e a origem RECORRENTE deixam de existir.
 * QUEM USA: migrate.
 * VEJA TAMBÉM: docs/specs/09-recorrencias.md (removida).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("UPDATE lancamentos SET origem = 'FORM' WHERE origem = 'RECORRENTE'");
        DB::statement('DROP INDEX IF EXISTS lancamentos_uma_geracao_por_mes');
        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_recorrencia_existe');
        DB::statement('ALTER TABLE lancamentos DROP COLUMN IF EXISTS recorrencia_id');
        Schema::dropIfExists('lancamentos_recorrentes');

        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_origem_valida');
        DB::statement("ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_origem_valida CHECK (origem IN ('FORM', 'MCP', 'AJUSTE'))");
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT lancamentos_origem_valida ON lancamentos IS
            'Spec 04 RN-02: portas de entrada FORM, MCP e AJUSTE. RECORRENTE saiu do produto.'
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_origem_valida');
        DB::statement("ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_origem_valida CHECK (origem IN ('FORM', 'MCP', 'RECORRENTE', 'AJUSTE'))");
        DB::statement('ALTER TABLE lancamentos ADD COLUMN recorrencia_id bigint NULL');
    }
};
