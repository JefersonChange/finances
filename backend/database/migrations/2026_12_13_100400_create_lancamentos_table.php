<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabela `lancamentos`: cada gasto ou retorno, com status (proposta ou fato).
 * POR QUE EXISTE: Spec 04, seção 6. É a tabela central do sistema: relatórios e MCP leem daqui.
 * CONCEITOS:
 *   - Várias invariantes são garantidas AQUI, no banco, além das Actions. Mesmo um UPDATE feito
 *     à mão no psql não consegue quebrá-las:
 *       [Invariante I1] aprovado sempre tem aprovado_por e aprovado_em;
 *       [Invariante I5] valor é NUMERIC(14,2), nunca float.
 *   - Não existe coluna `direcao`: a direção vem do tipo (Spec 03 RN-06, uma fonte da verdade só).
 *   - `documento_id` e `recorrencia_id` nascem sem chave estrangeira: as tabelas `documentos` (F3)
 *     e `lancamentos_recorrentes` (F5) ainda não existem. A FK entra na migration dessas fases.
 * VEJA TAMBÉM: app/Models/Lancamento.php, app/Actions/Lancamentos/, docs/adr/0001-proposta-vs-fato.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lancamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tipo_id')->constrained('tipos_lancamento')->restrictOnDelete();
            $table->unsignedBigInteger('documento_id')->nullable()->index();
            $table->string('descricao', 255);
            $table->decimal('valor', 14, 2);
            $table->date('data_competencia');
            $table->date('data_pagamento')->nullable();
            $table->string('origem', 12);
            $table->string('status', 10)->default('RASCUNHO');
            // Texto livre guardado para a busca textual / RAG futuro (Spec 15).
            $table->text('observacao')->nullable();

            $table->foreignId('criado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('aprovado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('aprovado_em')->nullable();
            $table->foreignId('desaprovado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('desaprovado_em')->nullable();
            $table->text('motivo_desaprovacao')->nullable();
            $table->foreignId('rejeitado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('rejeitado_em')->nullable();
            $table->text('motivo_rejeicao')->nullable();

            $table->foreignId('ajusta_lancamento_id')->nullable()->constrained('lancamentos')->restrictOnDelete();
            $table->string('idempotency_key', 100)->nullable()->unique('lancamentos_idempotency_key_unica');
            $table->unsignedBigInteger('recorrencia_id')->nullable();
            $table->timestampsTz();

            $table->index(['data_competencia', 'status']);
            $table->index('tipo_id');
        });

        $constraints = [
            'lancamentos_valor_positivo_ou_ajuste' => [
                "valor > 0 OR (origem = 'AJUSTE' AND valor <> 0)",
                'Invariante I5 / Spec 04 RN-14: só ajuste pode ser negativo, para reduzir um valor de mês fechado; nenhum lançamento vale zero.',
            ],
            'lancamentos_origem_valida' => [
                "origem IN ('FORM', 'DOCUMENTO', 'MCP', 'RECORRENTE', 'AJUSTE')",
                'Spec 04 RN-02: as cinco portas de entrada de um lançamento.',
            ],
            'lancamentos_status_valido' => [
                "status IN ('RASCUNHO', 'APROVADO', 'REJEITADO')",
                'Spec 04 RN-03: proposta (RASCUNHO), fato (APROVADO) ou descartado (REJEITADO).',
            ],
            'lancamentos_aprovado_tem_aprovador' => [
                "status <> 'APROVADO' OR (aprovado_por IS NOT NULL AND aprovado_em IS NOT NULL)",
                'Invariante I1: nenhum lançamento aprovado sem a pessoa e o momento da aprovação. Só humano aprova.',
            ],
            'lancamentos_rejeitado_tem_motivo' => [
                "status <> 'REJEITADO' OR motivo_rejeicao IS NOT NULL",
                'Spec 04 RN-05: toda rejeição explica o porquê.',
            ],
            'lancamentos_ajuste_aponta_original' => [
                "(origem = 'AJUSTE') = (ajusta_lancamento_id IS NOT NULL)",
                'Spec 04 RN-14: todo ajuste aponta para o lançamento que corrige, e só ajuste aponta.',
            ],
        ];

        foreach ($constraints as $nome => [$check, $comentario]) {
            DB::statement("ALTER TABLE lancamentos ADD CONSTRAINT {$nome} CHECK ({$check})");
            DB::statement("COMMENT ON CONSTRAINT {$nome} ON lancamentos IS ".DB::getPdo()->quote($comentario));
        }

        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT lancamentos_idempotency_key_unica ON lancamentos IS
            'Spec 04 RN-13: a mesma chave de idempotência nunca cria dois lançamentos (reenvio do MCP, clique duplo).'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('lancamentos');
    }
};
