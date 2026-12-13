<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabela `periodos_fechados`: um registro por mês congelado pelo admin.
 * POR QUE EXISTE AGORA (F1): as regras de lançamento da Spec 04 precisam saber se um mês está
 *   fechado (RN-14 ajuste, RN-15 bloqueio, RN-17 desaprovar). [Decisão] A tabela nasce na F1 com
 *   o schema da Spec 10. A ação de fechar, o snapshot calculado e o trigger da I7 chegam na F5.
 * CONCEITOS:
 *   - O mês é representado pelo dia 1 (`2026-03-01` = março de 2026).
 *   - `snapshot` (jsonb) + `snapshot_hash`: cópia do relatório no fechamento e sua impressão digital.
 * VEJA TAMBÉM: app/Models/PeriodoFechado.php, docs/specs/10-relatorios-e-fechamento.md (seção 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periodos_fechados', function (Blueprint $table): void {
            $table->date('competencia')->primary();
            $table->foreignId('fechado_por')->constrained('users')->restrictOnDelete();
            $table->timestampTz('fechado_em');
            $table->jsonb('snapshot');
            $table->char('snapshot_hash', 64);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE periodos_fechados ADD CONSTRAINT periodos_fechados_competencia_dia_1
            CHECK (extract(day from competencia) = 1)
        SQL);
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT periodos_fechados_competencia_dia_1 ON periodos_fechados IS
            'Spec 10: o mês é representado pelo dia 1; evita dois registros para o mesmo mês.'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('periodos_fechados');
    }
};
