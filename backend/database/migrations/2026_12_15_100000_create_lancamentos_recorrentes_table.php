<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabela de lançamentos recorrentes (salário, bolsa, mentoria mensal) e a ligação
 *   lancamentos.recorrencia_id → lancamentos_recorrentes.
 * POR QUE EXISTE: Spec 09. O comando `recorrencias:gerar` cria um RASCUNHO por mês a partir de
 *   cada recorrência; quem aprova continua sendo uma pessoa (I1).
 * CONCEITOS:
 *   - [Invariante "uma geração por mês"] índice único parcial em
 *     (recorrencia_id, date_trunc('month', data_competencia)): rodar o agendador duas vezes no
 *     mesmo dia não duplica o rascunho, mesmo com dois processos ao mesmo tempo.
 *   - [Invariante I5] valor NUMERIC(14,2) e > 0.
 * VEJA TAMBÉM: docs/specs/09-recorrencias.md, app/Actions/Recorrencias/.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lancamentos_recorrentes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('funcionario_id')->constrained('funcionarios')->restrictOnDelete();
            $table->foreignId('tipo_id')->constrained('tipos_lancamento')->restrictOnDelete();
            $table->string('descricao', 255);
            $table->decimal('valor', 14, 2);
            $table->smallInteger('dia_do_mes');
            $table->date('inicio');
            $table->date('fim')->nullable();
            $table->boolean('ativo')->default(true);
            $table->foreignId('criado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['ativo', 'inicio']);
        });

        DB::statement('ALTER TABLE lancamentos_recorrentes ADD CONSTRAINT recorrencia_valor_positivo CHECK (valor > 0)');
        DB::statement("COMMENT ON CONSTRAINT recorrencia_valor_positivo ON lancamentos_recorrentes IS '[Invariante I5] Spec 09 RN-01: valor maior que zero.'");
        DB::statement('ALTER TABLE lancamentos_recorrentes ADD CONSTRAINT recorrencia_dia_valido CHECK (dia_do_mes BETWEEN 1 AND 31)');
        DB::statement("COMMENT ON CONSTRAINT recorrencia_dia_valido ON lancamentos_recorrentes IS 'Spec 09 RN-01: dia do mês de 1 a 31 (31 em fevereiro vira o último dia, RN-02).'");
        DB::statement('ALTER TABLE lancamentos_recorrentes ADD CONSTRAINT recorrencia_fim_depois_do_inicio CHECK (fim IS NULL OR fim >= inicio)');
        DB::statement("COMMENT ON CONSTRAINT recorrencia_fim_depois_do_inicio ON lancamentos_recorrentes IS 'Spec 09 RN-01: o fim, se houver, não vem antes do início.'");

        DB::statement('ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_recorrencia_existe FOREIGN KEY (recorrencia_id) REFERENCES lancamentos_recorrentes (id) ON DELETE RESTRICT');
        DB::statement("COMMENT ON CONSTRAINT lancamentos_recorrencia_existe ON lancamentos IS 'Spec 09: lançamento gerado aponta para a recorrência que o gerou; recorrência com lançamentos não é apagada (só desativada).'");

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX lancamentos_uma_geracao_por_mes
            ON lancamentos (recorrencia_id, (date_trunc('month', data_competencia::timestamp)))
            WHERE recorrencia_id IS NOT NULL
        SQL);
        DB::statement("COMMENT ON INDEX lancamentos_uma_geracao_por_mes IS 'Spec 09 RN-05: uma geração por recorrência por mês; protege contra o agendador rodar duas vezes.'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS lancamentos_uma_geracao_por_mes');
        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_recorrencia_existe');
        Schema::dropIfExists('lancamentos_recorrentes');
    }
};
