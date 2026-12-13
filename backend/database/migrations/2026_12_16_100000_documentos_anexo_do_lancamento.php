<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: documento passa a ser anexo de um lançamento (ADR 11 / Spec 05 RN-14).
 * POR QUE EXISTE: o tipo (gasto/retorno) vive só no lançamento; o comprovante não classifica.
 *   A FK inverte: documentos.lancamento_id, some lancamentos.documento_id, some origem DOCUMENTO.
 * QUEM USA: EnviarDocumento, AprovarDocumento, Lancamento::documentos.
 * VEJA TAMBÉM: docs/adr/0011-documento-anexo-do-lancamento.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos', function (Blueprint $table): void {
            $table->foreignId('lancamento_id')->nullable()->after('id')
                ->constrained('lancamentos')->restrictOnDelete();
        });

        // Dados da F3: o lançamento apontava para o documento.
        DB::statement(<<<'SQL'
            UPDATE documentos d
            SET lancamento_id = l.id
            FROM lancamentos l
            WHERE l.documento_id = d.id AND d.lancamento_id IS NULL
        SQL);

        $orfaos = (int) DB::table('documentos')->whereNull('lancamento_id')->count();
        if ($orfaos > 0) {
            throw new RuntimeException(
                "Há {$orfaos} documento(s) sem lançamento. Associe ou apague antes desta migration (ADR 11)."
            );
        }

        DB::statement('ALTER TABLE documentos ALTER COLUMN lancamento_id SET NOT NULL');
        DB::statement('CREATE INDEX documentos_lancamento_id_indice ON documentos (lancamento_id)');
        DB::statement(<<<'SQL'
            COMMENT ON COLUMN documentos.lancamento_id IS
            'ADR 11 / Spec 05 RN-14: todo comprovante pertence a um lançamento já cadastrado; o tipo fica no lançamento.'
        SQL);

        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_documento_existe');
        Schema::table('lancamentos', function (Blueprint $table): void {
            $table->dropColumn('documento_id');
        });

        DB::statement("UPDATE lancamentos SET origem = 'FORM' WHERE origem = 'DOCUMENTO'");
        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_origem_valida');
        DB::statement("ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_origem_valida CHECK (origem IN ('FORM', 'MCP', 'RECORRENTE', 'AJUSTE'))");
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT lancamentos_origem_valida ON lancamentos IS
            'Spec 04 RN-02 / ADR 11: anexo não muda a origem; DOCUMENTO saiu da v1.'
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_origem_valida');
        DB::statement("ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_origem_valida CHECK (origem IN ('FORM', 'DOCUMENTO', 'MCP', 'RECORRENTE', 'AJUSTE'))");

        Schema::table('lancamentos', function (Blueprint $table): void {
            $table->unsignedBigInteger('documento_id')->nullable()->index();
        });
        DB::statement(<<<'SQL'
            UPDATE lancamentos l
            SET documento_id = d.id
            FROM documentos d
            WHERE d.lancamento_id = l.id AND l.documento_id IS NULL
        SQL);
        DB::statement('ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_documento_existe FOREIGN KEY (documento_id) REFERENCES documentos (id) ON DELETE RESTRICT');

        Schema::table('documentos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lancamento_id');
        });
    }
};
