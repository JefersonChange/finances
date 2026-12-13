<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * O QUE É: comprovante pode existir antes do lançamento (cadastro: documento primeiro).
 * POR QUE EXISTE: [ADR 11] a extração preenche o formulário; o humano escolhe o tipo e salva.
 *   Até o save, lancamento_id fica NULL. Nunca o modelo escolhe tipo.
 * VEJA TAMBÉM: docs/adr/0011-documento-anexo-do-lancamento.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE documentos ALTER COLUMN lancamento_id DROP NOT NULL');
        DB::statement(<<<'SQL'
            COMMENT ON COLUMN documentos.lancamento_id IS
            'ADR 11: preenchido quando o humano salva o lançamento. NULL enquanto a extração sugere os campos do formulário. Tipo nunca vem do documento.'
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE documentos ALTER COLUMN lancamento_id SET NOT NULL');
    }
};
