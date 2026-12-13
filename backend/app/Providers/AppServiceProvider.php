<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\PapelUsuario;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * O QUE É: configuração da aplicação feita na inicialização.
 * POR QUE EXISTE: registra o "apelido" dos models na auditoria e a permissão de ver a auditoria.
 * CONCEITOS:
 *   - [Laravel] Morph map: em vez de gravar `App\Models\Lancamento` em `auditoria.subject_type`,
 *     grava `lancamento`. Renomear uma classe no futuro não quebra o histórico, e o filtro
 *     `?alvo_tipo=lancamento` da tela de Auditoria fica legível.
 *   - [Laravel] Gate: permissão que não pertence a um model específico (ver a auditoria).
 *     Permissões sobre models ficam nas Policies em app/Policies (descobertas pelo nome).
 * VEJA TAMBÉM: app/Policies/, docs/specs/01-autenticacao-e-papeis.md (matriz da seção 3).
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Relation::morphMap([
            'usuario' => User::class,
            'funcionario' => Funcionario::class,
            'tipo_lancamento' => TipoLancamento::class,
            'lancamento' => Lancamento::class,
        ]);

        // [Spec 01, matriz] Só o admin vê a auditoria.
        Gate::define('ver-auditoria', fn (User $usuario): bool => $usuario->temPapel(PapelUsuario::Admin));
    }
}
