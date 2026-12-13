<?php

declare(strict_types=1);

use App\Enums\PapelUsuario;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O QUE É: acrescenta `papel` e `ativo` à tabela `users` criada pelo Laravel.
 * POR QUE EXISTE: a Spec 01 exige um papel por usuário (RN-04) e a possibilidade de
 *   desativar alguém sem apagar o histórico dele (RN-06).
 * CONCEITOS:
 *   - [Laravel] Migration: arquivo versionado que muda o banco. Nunca se edita uma migration já
 *     commitada; cria-se outra, como esta, que altera a tabela existente.
 *   - CHECK constraint: regra que o próprio Postgres confere em todo INSERT/UPDATE.
 * VEJA TAMBÉM: app/Enums/PapelUsuario.php, docs/specs/01-autenticacao-e-papeis.md (seção 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // String + CHECK (e não um tipo ENUM do Postgres) porque acrescentar um papel no futuro
            // vira só trocar a constraint, sem `ALTER TYPE`, que é mais chato de migrar.
            $table->string('papel', 20)->default(PapelUsuario::Consulta->value);
            $table->boolean('ativo')->default(true);
        });

        $valores = "'".implode("','", PapelUsuario::valores())."'";

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_papel_valido CHECK (papel IN ({$valores}))");
        // O comentário fica gravado no próprio banco: quem olhar a constraint no psql entende por que ela existe.
        DB::statement('COMMENT ON CONSTRAINT users_papel_valido ON users IS '
            ."'Spec 01 RN-04: todo usuario tem exatamente um dos papeis conhecidos; barra papel invalido gravado por SQL direto.'");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_papel_valido');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['papel', 'ativo']);
        });
    }
};
