<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabelas `documentos` (cada arquivo enviado) e `documento_paginas` (imagens geradas
 *   para o visualizador e para o modelo).
 * POR QUE EXISTE: Spec 05, seção 6.
 * CONCEITOS:
 *   - [Invariante I6] UNIQUE(sha256): o mesmo arquivo nunca entra duas vezes. UNIQUE(chave_acesso)
 *     parcial (só não nulos): a mesma nota não entra por arquivos diferentes (XML e PDF dela).
 *   - [Invariante I1] O CHECK de status não sabe QUEM mudou o status. Quem garante que Job não
 *     aprova é a máquina de estados (exige um User nas transições humanas); quem aprovou fica nos
 *     lançamentos criados (aprovado_por), protegidos pelo CHECK de I1 da tabela lancamentos.
 *   - `version`: lock otimista da revisão (Spec 08 RN-04).
 * VEJA TAMBÉM: app/Models/Documento.php, app/Domain/Documentos/DocumentoStateMachine.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique('documentos_uuid_unico');
            $table->string('formato', 10);
            $table->string('nome_original', 255);
            $table->char('sha256', 64)->unique('documentos_sha256_unico');
            $table->char('chave_acesso', 44)->nullable();
            $table->string('storage_path', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('tamanho_bytes');
            $table->unsignedSmallInteger('paginas')->nullable();
            $table->string('status', 20)->default('RECEBIDO');
            $table->text('texto_extraido')->nullable();
            $table->jsonb('extracao')->nullable();
            $table->jsonb('erro')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('revisando_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revisando_desde')->nullable();
            $table->foreignId('enviado_por')->constrained('users')->restrictOnDelete();
            $table->text('motivo_rejeicao')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
        });

        $constraints = [
            'documentos_formato_valido' => [
                "formato IN ('NFE_XML', 'PDF', 'IMAGEM')",
                'Spec 05 RN-01: formatos aceitos, detectados pelo conteúdo do arquivo.',
            ],
            'documentos_status_valido' => [
                "status IN ('RECEBIDO', 'NORMALIZANDO', 'EXTRAINDO', 'AGUARDANDO_REVISAO', 'APROVADO', 'REJEITADO', 'FALHA')",
                'Spec 05 RN-07: estados da máquina de estados do documento.',
            ],
            'documentos_sha256_formato' => [
                "sha256 ~ '^[0-9a-f]{64}$'",
                'Invariante I6: o hash precisa ser um SHA-256 hexadecimal minúsculo para a comparação de duplicata funcionar.',
            ],
            'documentos_chave_acesso_44_digitos' => [
                "chave_acesso IS NULL OR chave_acesso ~ '^[0-9]{44}$'",
                'Spec 06 RN-15: chave de acesso de NF-e/NFC-e tem exatamente 44 dígitos.',
            ],
            'documentos_rejeitado_tem_motivo' => [
                "status <> 'REJEITADO' OR motivo_rejeicao IS NOT NULL",
                'Spec 08 RN-11: toda rejeição de documento explica o porquê.',
            ],
            'documentos_version_positiva' => [
                'version >= 1',
                'Spec 08 RN-04: o lock otimista conta a partir de 1.',
            ],
        ];

        foreach ($constraints as $nome => [$check, $comentario]) {
            DB::statement("ALTER TABLE documentos ADD CONSTRAINT {$nome} CHECK ({$check})");
            DB::statement("COMMENT ON CONSTRAINT {$nome} ON documentos IS ".DB::getPdo()->quote($comentario));
        }

        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT documentos_sha256_unico ON documentos IS
            'Invariante I6: o mesmo arquivo (mesmo SHA-256 do original) nunca entra duas vezes.'
        SQL);
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT documentos_uuid_unico ON documentos IS
            'Spec 05 RN-05: o uuid é o nome do arquivo no disco; dois documentos nunca dividem o mesmo arquivo.'
        SQL);
        // Índice único PARCIAL: vários documentos podem não ter chave (imagem, recibo), mas a mesma
        // chave nunca aparece duas vezes. Índice não aceita COMMENT ON CONSTRAINT; vai no índice.
        DB::statement('CREATE UNIQUE INDEX documentos_chave_acesso_unica ON documentos (chave_acesso) WHERE chave_acesso IS NOT NULL');
        DB::statement(<<<'SQL'
            COMMENT ON INDEX documentos_chave_acesso_unica IS
            'Invariante I6: a mesma nota (mesma chave de acesso) não entra por arquivos diferentes, como o XML e o PDF dela.'
        SQL);

        Schema::create('documento_paginas', function (Blueprint $table): void {
            $table->foreignId('documento_id')->constrained('documentos')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->string('storage_path', 255);
            $table->unsignedInteger('largura');
            $table->unsignedInteger('altura');
        });
        DB::statement('ALTER TABLE documento_paginas ADD CONSTRAINT documento_paginas_uma_por_numero PRIMARY KEY (documento_id, numero)');
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT documento_paginas_uma_por_numero ON documento_paginas IS
            'Spec 05 RN-06: cada página do documento tem uma imagem só; reprocessar regrava a mesma linha.'
        SQL);
        DB::statement('ALTER TABLE documento_paginas ADD CONSTRAINT documento_paginas_numero_positivo CHECK (numero >= 1)');
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT documento_paginas_numero_positivo ON documento_paginas IS
            'Spec 05 RN-06: páginas são numeradas a partir de 1, como o leitor de PDF mostra.'
        SQL);

        // F1 criou lancamentos.documento_id sem FK porque esta tabela ainda não existia.
        DB::statement('ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_documento_existe FOREIGN KEY (documento_id) REFERENCES documentos (id) ON DELETE RESTRICT');
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT lancamentos_documento_existe ON lancamentos IS
            'Spec 08 RN-10: lançamento criado na revisão aponta para um documento que existe; documento com lançamento não é apagado.'
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_documento_existe');
        Schema::dropIfExists('documento_paginas');
        Schema::dropIfExists('documentos');
    }
};
