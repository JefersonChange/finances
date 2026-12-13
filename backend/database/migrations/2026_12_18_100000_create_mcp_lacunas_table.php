<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: cria `mcp_lacunas`, as perguntas que o cliente MCP não conseguiu responder com as tools.
 * POR QUE EXISTE: [Spec 12 RN-09] a tool `registrar_lacuna` grava aqui. É o sinal para decidir,
 *   no futuro, se vale criar busca textual ou RAG (Spec 15): perguntas qualitativas que se repetem.
 * QUEM USA: RegistrarLacunaMcp (grava), McpController::lacunas (tela de Configurações MCP, admin).
 * CONCEITOS:
 *   - [Invariante I9] `pergunta` e `contexto` já chegam MASCARADOS (sem CPF/CNPJ válido). A
 *     máscara é aplicada na Action, antes do INSERT; o banco nunca vê o texto original.
 *   - `criado_em` em timestamptz (fuso America/Sao_Paulo na exibição).
 * VEJA TAMBÉM: docs/specs/12-servidor-mcp.md (seção 6), app/Models/McpLacuna.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE mcp_lacunas (
                id bigserial PRIMARY KEY,
                pergunta text NOT NULL,
                contexto text NULL,
                -- RESTRICT: o histórico de lacunas não some se alguém tentar apagar o usuário do MCP.
                user_id bigint NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
                criado_em timestamptz NOT NULL DEFAULT now(),
                -- [Spec 12 RN-04] Os limites da tool também valem no banco (até 2000 caracteres).
                CONSTRAINT mcp_lacunas_pergunta_tamanho CHECK (char_length(pergunta) BETWEEN 1 AND 2000),
                CONSTRAINT mcp_lacunas_contexto_tamanho CHECK (contexto IS NULL OR char_length(contexto) <= 2000)
            )
            SQL);

        DB::statement('CREATE INDEX mcp_lacunas_criado_em_idx ON mcp_lacunas (criado_em)');
        DB::statement("COMMENT ON CONSTRAINT mcp_lacunas_pergunta_tamanho ON mcp_lacunas IS 'Spec 12 RN-04: pergunta entre 1 e 2000 caracteres (já mascarada, I9)'");
        DB::statement("COMMENT ON CONSTRAINT mcp_lacunas_contexto_tamanho ON mcp_lacunas IS 'Spec 12 RN-04: contexto opcional, até 2000 caracteres (já mascarado, I9)'");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS mcp_lacunas');
    }
};
