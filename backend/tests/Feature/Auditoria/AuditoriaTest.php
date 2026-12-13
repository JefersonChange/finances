<?php

declare(strict_types=1);

/*
 * O QUE É: testes da trilha de auditoria.
 * PROVA: [Spec 01] RN-09 (login, falha de login, logout registrados), RN-10 (não edita nem apaga)
 *   e a matriz (só admin vê a auditoria).
 */

use App\Enums\PapelUsuario;
use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    RateLimiter::clear('login:auditada@exemplo.test|127.0.0.1');
});

it('RN-09: registra login, falha de login (sem a senha tentada) e logout', function (): void {
    User::factory()->create(['email' => 'auditada@exemplo.test', 'password' => 'senha-correta-1']);
    $spa = $this->withHeaders(cabecalhosDaSpa());

    $spa->postJson('/api/v1/login', ['email' => 'auditada@exemplo.test', 'password' => 'senha-errada-xyz'])->assertUnprocessable();
    $spa->postJson('/api/v1/login', ['email' => 'auditada@exemplo.test', 'password' => 'senha-correta-1'])->assertOk();
    $spa->postJson('/api/v1/logout')->assertNoContent();

    expect(Auditoria::query()->orderBy('id')->pluck('event')->all())
        ->toBe(['auth.login_falhou', 'auth.login', 'auth.logout'])
        ->and(json_encode(Auditoria::all()->pluck('properties')))->not->toContain('senha-errada-xyz');
});

it('RN-10: registro de auditoria não pode ser editado nem apagado', function (): void {
    activity()->event('teste.evento')->log('teste.evento');
    $registro = Auditoria::query()->firstOrFail();

    expect(fn () => $registro->update(['event' => 'alterado']))->toThrow(LogicException::class)
        ->and(fn () => $registro->delete())->toThrow(LogicException::class);
});

it('Matriz: só admin lista a auditoria, com filtro por ação', function (): void {
    $admin = User::factory()->admin()->create();
    activity()->event('lancamento.aprovado')->causedBy($admin)->log('lancamento.aprovado');
    activity()->event('funcionario.criado')->causedBy($admin)->log('funcionario.criado');

    entrarComo(PapelUsuario::Revisor)->getJson('/api/v1/auditoria')->assertForbidden();

    entrarComo($admin)
        ->getJson('/api/v1/auditoria?acao=lancamento.aprovado')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.acao', 'lancamento.aprovado')
        ->assertJsonPath('data.0.causer.id', $admin->id);
});
