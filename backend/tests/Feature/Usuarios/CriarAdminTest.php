<?php

declare(strict_types=1);

/*
 * O QUE É: testes do comando usuarios:criar-admin.
 * PROVA: [Spec 01] RN-03 (primeiro admin criado pelo terminal) e RN-04 (papel válido no banco).
 */

use App\Enums\PapelUsuario;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('RN-03: cria um admin com a senha guardada como hash', function (): void {
    $this->artisan('usuarios:criar-admin')
        ->expectsQuestion('Nome', 'Admin Teste')
        ->expectsQuestion('E-mail', 'Admin@Exemplo.test')
        ->expectsQuestion('Senha (mínimo 12 caracteres)', 'uma-senha-longa')
        ->expectsQuestion('Repita a senha', 'uma-senha-longa')
        ->assertSuccessful();

    $admin = User::where('email', 'admin@exemplo.test')->firstOrFail();

    expect($admin->papel)->toBe(PapelUsuario::Admin)
        ->and($admin->ativo)->toBeTrue()
        ->and($admin->getAuthPassword())->not->toBe('uma-senha-longa')
        ->and(Hash::check('uma-senha-longa', $admin->getAuthPassword()))->toBeTrue();
});

it('RN-03: senhas diferentes não criam nada', function (): void {
    $this->artisan('usuarios:criar-admin')
        ->expectsQuestion('Nome', 'Admin Teste')
        ->expectsQuestion('E-mail', 'admin@exemplo.test')
        ->expectsQuestion('Senha (mínimo 12 caracteres)', 'uma-senha-longa')
        ->expectsQuestion('Repita a senha', 'outra-senha-longa')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

it('RN-04: o banco recusa papel inválido gravado por SQL direto (CHECK users_papel_valido)', function (): void {
    $usuario = User::factory()->create();

    expect(fn () => DB::update('UPDATE users SET papel = ? WHERE id = ?', ['superadmin', $usuario->id]))
        ->toThrow(QueryException::class, 'users_papel_valido');
});
