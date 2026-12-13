<?php

declare(strict_types=1);

/*
 * O QUE É: testes da gestão de usuários pelo admin.
 * PROVA: [Spec 01] RN-03, RN-06, RN-07, RN-12 e os critérios de aceite da seção 10.
 */

use App\Enums\PapelUsuario;
use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('RN-03: visitante recebe 401 e revisor recebe 403 ao criar usuário', function (): void {
    $dados = ['name' => 'Nova Pessoa', 'email' => 'nova@exemplo.test', 'papel' => 'revisor', 'password' => 'senha-bem-longa-1'];

    $this->withHeaders(cabecalhosDaSpa())->postJson('/api/v1/usuarios', $dados)->assertUnauthorized();
    entrarComo(PapelUsuario::Revisor)->postJson('/api/v1/usuarios', $dados)->assertForbidden();
});

it('RN-03: admin cria usuário; a auditoria não guarda a senha', function (): void {
    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/usuarios', [
            'name' => 'Nova Pessoa',
            'email' => 'Nova@Exemplo.test',
            'papel' => 'revisor',
            'password' => 'senha-bem-longa-1',
        ])
        ->assertCreated()
        ->assertJsonPath('data.email', 'nova@exemplo.test')
        ->assertJsonPath('data.ativo', true)
        ->assertJsonMissingPath('data.password');

    $registro = Auditoria::query()->where('event', 'usuario.criado')->sole();
    expect(json_encode($registro->properties))->not->toContain('senha-bem-longa-1');
});

it('RN-07: o único admin ativo não consegue se rebaixar (409)', function (): void {
    $admin = User::factory()->admin()->create();

    entrarComo($admin)
        ->patchJson("/api/v1/usuarios/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'papel' => 'revisor', 'ativo' => true,
        ])
        ->assertConflict();

    expect($admin->fresh()?->papel)->toBe(PapelUsuario::Admin);
});

it('RN-07: com outro admin ativo, rebaixar é permitido', function (): void {
    $admin = User::factory()->admin()->create();
    User::factory()->admin()->create();

    entrarComo($admin)
        ->patchJson("/api/v1/usuarios/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'papel' => 'revisor', 'ativo' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.papel', 'revisor');
});

it('RN-06: usuário desativado pelo admin recebe 401 na próxima requisição', function (): void {
    $revisor = User::factory()->revisor()->create();
    $admin = User::factory()->admin()->create();

    entrarComo($revisor)->getJson('/api/v1/me')->assertOk();

    entrarComo($admin)->patchJson("/api/v1/usuarios/{$revisor->id}", [
        'name' => $revisor->name, 'email' => $revisor->email, 'papel' => 'revisor', 'ativo' => false,
    ])->assertOk();

    // A próxima requisição do revisor carrega o usuário do banco, já desativado.
    entrarComo($revisor->fresh() ?? $revisor)->getJson('/api/v1/me')->assertUnauthorized();
});

it('RN-12: admin redefine a senha; a redefinição é auditada sem a senha', function (): void {
    $admin = User::factory()->admin()->create();
    $alvo = User::factory()->consulta()->create();

    entrarComo($admin)->patchJson("/api/v1/usuarios/{$alvo->id}", [
        'name' => $alvo->name, 'email' => $alvo->email, 'papel' => 'consulta', 'ativo' => true,
        'password' => 'nova-senha-bem-longa',
    ])->assertOk();

    expect(Hash::check('nova-senha-bem-longa', (string) $alvo->fresh()?->password))->toBeTrue()
        ->and(Auditoria::query()->where('event', 'usuario.senha_redefinida')->count())->toBe(1)
        ->and(json_encode(Auditoria::all()->pluck('properties')))->not->toContain('nova-senha-bem-longa');
});
