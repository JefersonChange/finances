<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabela `grupos` e a coluna opcional `itens.grupo_id`.
 * POR QUE EXISTE: Spec 16. Um item pode ser classificado (Educação, Moradia...), mas não precisa.
 *   A cor fica no grupo, em hexadecimal, para o painel da tela pintar o mesmo grupo sempre igual.
 * CONCEITOS:
 *   - `nome_normalizado`: o nome em minúsculas, sem acento e sem espaços nas pontas. O UNIQUE
 *     fica nele para "Educação" e "educacao " contarem como o mesmo grupo (a mesma ideia dos itens).
 *   - `grupo_id` NULL: o item existe sem grupo. A FK é RESTRICT para ninguém apagar o grupo
 *     enquanto algum item ainda aponta para ele (o item em si não some).
 * VEJA TAMBÉM: app/Models/Grupo.php, docs/specs/16-grupos.md, docs/adr/0013-grupo-opcional-do-item.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grupos', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 80);
            $table->string('nome_normalizado', 80);
            // 7 caracteres: "#" + 6 dígitos. O CHECK abaixo exige maiúsculas.
            $table->char('cor', 7);
            $table->timestampsTz();

            $table->unique('nome_normalizado', 'grupos_nome_unico');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE grupos ADD CONSTRAINT grupos_cor_hex
            CHECK (cor ~ '^#[0-9A-F]{6}$')
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT grupos_nome_unico ON grupos IS
            'Spec 16 RN-03: impede "Educação" e "educacao" como grupos diferentes.'
        SQL);
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT grupos_cor_hex ON grupos IS
            'Spec 16 RN-04: a cor do grupo é sempre hexadecimal #RRGGBB em maiúsculas, nunca um nome de cor solto.'
        SQL);

        Schema::table('itens', function (Blueprint $table): void {
            // [Spec 16 RN-01] Opcional de propósito: a maioria dos itens pode nascer sem grupo.
            $table->foreignId('grupo_id')
                ->nullable()
                ->constrained('grupos')
                ->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT itens_grupo_id_foreign ON itens IS
            'Spec 16 RN-02: grupo é opcional (NULL permitido). RESTRICT impede apagar um grupo que ainda classifica algum item.'
        SQL);
    }

    public function down(): void
    {
        Schema::table('itens', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('grupo_id');
        });

        Schema::dropIfExists('grupos');
    }
};
