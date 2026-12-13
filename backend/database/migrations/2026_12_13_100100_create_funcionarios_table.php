<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabela `funcionarios`: as pessoas cujo custo e retorno o sistema acompanha.
 * POR QUE EXISTE: Spec 02, seção 6.
 * CONCEITOS:
 *   - O CPF é guardado DUAS vezes, de formas diferentes:
 *       `cpf`      → cifrado pela aplicação (dá para ler de volta, só com a APP_KEY);
 *       `cpf_hash` → HMAC-SHA256 (não dá para ler de volta; serve para UNIQUE e busca exata).
 *     Um valor cifrado muda a cada gravação (tem um "sal" aleatório), então não serve para UNIQUE.
 *   - Toda constraint tem COMMENT explicando o que protege (CLAUDE.md).
 * VEJA TAMBÉM: app/Models/Funcionario.php, app/Support/Cpf.php, docs/specs/02-funcionarios.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funcionarios', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 150);
            // text e não varchar(11): o valor cifrado ocupa ~200 caracteres.
            $table->text('cpf');
            $table->char('cpf_hash', 64)->unique('funcionarios_cpf_hash_unico');
            $table->string('cargo', 100);
            $table->string('centro_custo', 50)->nullable();
            $table->boolean('ativo')->default(true);
            $table->date('admitido_em');
            $table->date('desligado_em')->nullable();
            $table->timestampsTz();

            // Lista padrão: ativos primeiro, em ordem alfabética.
            $table->index(['ativo', 'nome']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE funcionarios ADD CONSTRAINT funcionarios_desligado_depois_de_admitido
            CHECK (desligado_em IS NULL OR desligado_em >= admitido_em)
        SQL);

        // [Spec 02 RN-07] Índice da busca por nome sem diferenciar maiúscula/acento.
        DB::statement('CREATE INDEX funcionarios_nome_busca_idx ON funcionarios (lower(f_unaccent(nome)))');

        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT funcionarios_cpf_hash_unico ON funcionarios IS
            'Spec 02 RN-04: impede CPF duplicado sem guardar o CPF em claro (o hash é HMAC com chave dedicada).'
        SQL);
        DB::statement(<<<'SQL'
            COMMENT ON CONSTRAINT funcionarios_desligado_depois_de_admitido ON funcionarios IS
            'Spec 02 RN-01: ninguém é desligado antes de ser admitido.'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('funcionarios');
    }
};
