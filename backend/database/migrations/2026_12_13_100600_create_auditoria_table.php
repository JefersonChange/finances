<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * O QUE É: tabela `auditoria`: quem fez o quê, quando, em qual registro.
 * POR QUE EXISTE: Spec 01 RN-09. É a tabela do pacote spatie/laravel-activitylog com outro nome.
 * CONCEITOS:
 *   - "Morph" (polimórfico): `subject_type` + `subject_id` apontam para qualquer model
 *     (lancamento, funcionario...). `causer_*` aponta para quem fez (o usuário).
 *   - `event` guarda a ação no formato `recurso.acao` (ex.: `lancamento.aprovado`).
 *   - `properties` (jsonb) guarda antes/depois, já sem CPF nem senha.
 * VEJA TAMBÉM: app/Models/Auditoria.php, app/Actions/Auditoria/RegistrarAuditoria.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria', function (Blueprint $table): void {
            $table->id();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            $table->nullableMorphs('subject', 'auditoria_subject');
            $table->string('event')->nullable()->index();
            $table->nullableMorphs('causer', 'auditoria_causer');
            $table->jsonb('attribute_changes')->nullable();
            $table->jsonb('properties')->nullable();
            $table->timestampsTz();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
    }
};
