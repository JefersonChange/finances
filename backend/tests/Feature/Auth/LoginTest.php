<?php

declare(strict_types=1);

/*
 * O QUE É: testes do login, logout e /me da SPA.
 * PROVA: [Spec 01] RN-01, RN-06, RN-08 e o contrato da seção 7.
 * NOTA: a proteção CSRF (RN-02) não é testada aqui: o Laravel a desliga de propósito nos testes
 *   automatizados (`runningUnitTests()`). Ela é provada no E2E (frontend/e2e/login.spec.ts),
 *   que passa pelo fluxo real: GET /sanctum/csrf-cookie → POST /login.
 */

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    RateLimiter::clear('login:ana@exemplo.test|127.0.0.1');
});

it('RN-01: login com senha certa devolve o usuário e nenhum token no corpo', function (): void {
    User::factory()->revisor()->create(['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1']);

    $resposta = $this->withHeaders(cabecalhosDaSpa())
        ->postJson('/api/v1/login', ['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1']);

    $resposta->assertOk()
        ->assertJsonPath('data.email', 'ana@exemplo.test')
        ->assertJsonPath('data.papel', 'revisor')
        ->assertJsonMissingPath('data.token')
        ->assertJsonMissingPath('token')
        ->assertJsonMissingPath('data.password');

    $this->assertAuthenticated('web');
});

it('RN-01: e-mail com maiúsculas e espaços encontra o mesmo usuário', function (): void {
    User::factory()->create(['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1']);

    $this->withHeaders(cabecalhosDaSpa())
        ->postJson('/api/v1/login', ['email' => ' ana@exemplo.test ', 'password' => 'senha-correta-1'])
        ->assertOk();
});

it('RN-01: senha errada devolve 422 no campo email, sem dizer se o e-mail existe', function (): void {
    User::factory()->create(['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1']);

    $this->withHeaders(cabecalhosDaSpa())
        ->postJson('/api/v1/login', ['email' => 'ana@exemplo.test', 'password' => 'errada'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'E-mail ou senha incorretos.']);

    $this->assertGuest('web');
});

it('valida os campos obrigatórios com mensagens em português', function (): void {
    $this->withHeaders(cabecalhosDaSpa())
        ->postJson('/api/v1/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'Informe o e-mail.', 'password' => 'Informe a senha.']);
});

it('RN-06: usuário desativado não consegue logar e recebe a mesma mensagem de senha errada', function (): void {
    User::factory()->inativo()->create(['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1']);

    $this->withHeaders(cabecalhosDaSpa())
        ->postJson('/api/v1/login', ['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'E-mail ou senha incorretos.']);
});

it('RN-06: usuário desativado durante a sessão recebe 401 na próxima requisição', function (): void {
    $usuario = User::factory()->create();

    $this->actingAs($usuario, 'web')->withHeaders(cabecalhosDaSpa())->getJson('/api/v1/me')->assertOk();

    $usuario->update(['ativo' => false]);

    $this->actingAs($usuario->fresh() ?? $usuario, 'web')
        ->withHeaders(cabecalhosDaSpa())
        ->getJson('/api/v1/me')
        ->assertUnauthorized();
});

it('RN-08: a sexta tentativa errada em um minuto recebe 429', function (): void {
    User::factory()->create(['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1']);

    foreach (range(1, 5) as $tentativa) {
        $this->withHeaders(cabecalhosDaSpa())
            ->postJson('/api/v1/login', ['email' => 'ana@exemplo.test', 'password' => "errada-{$tentativa}"])
            ->assertUnprocessable();
    }

    // Até a senha CERTA é recusada enquanto o bloqueio vale: é isso que segura a força bruta.
    $this->withHeaders(cabecalhosDaSpa())
        ->postJson('/api/v1/login', ['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1'])
        ->assertTooManyRequests();
});

it('GET /me sem sessão devolve 401', function (): void {
    $this->withHeaders(cabecalhosDaSpa())->getJson('/api/v1/me')->assertUnauthorized();
});

it('GET /me com sessão devolve o usuário logado', function (): void {
    $usuario = User::factory()->admin()->create();

    $this->actingAs($usuario, 'web')
        ->withHeaders(cabecalhosDaSpa())
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $usuario->id,
            'name' => $usuario->name,
            'email' => $usuario->email,
            'papel' => 'admin',
        ]]);
});

it('logout encerra a sessão', function (): void {
    User::factory()->create(['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1']);

    $this->withHeaders(cabecalhosDaSpa())
        ->postJson('/api/v1/login', ['email' => 'ana@exemplo.test', 'password' => 'senha-correta-1'])
        ->assertOk();

    $this->withHeaders(cabecalhosDaSpa())->postJson('/api/v1/logout')->assertNoContent();

    $this->assertGuest('web');
});
