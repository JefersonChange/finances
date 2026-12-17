<?php

declare(strict_types=1);

/*
 * O QUE É: testes da porta HTTP do MCP (/mcp) e do comando que gera o token.
 * PROVA: [Spec 12] RN-03 (sem token ou token errado → 401, nenhuma tool roda; token certo → responde),
 *   RN-03b (gerar de novo troca o token; o .env guarda só o hash), RN-03c (MCP desligado; usuário
 *   inexistente ou desativado → 401), RN-07/I2 (tool `aprovar_lancamento` não existe), RN-11 (60
 *   chamadas por minuto), RN-12 (auditoria `mcp.token_gerado` sem o token).
 * CONCEITOS:
 *   - O corpo é JSON-RPC 2.0, como um cliente MCP de verdade manda.
 * NOTA: tokens gerados na hora; nenhum segredo fixo no teste.
 */

use App\Enums\PapelUsuario;
use App\Mcp\UsuarioMcp;
use App\Models\Auditoria;
use App\Models\Item;
use App\Models\Lancamento;
use App\Models\McpLacuna;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApoioMcp;

/** Configura um token novo (só o hash na config) e devolve o token em texto. */
function tokenMcp(): string
{
    $token = bin2hex(random_bytes(32));
    config(['finances.mcp.token_hash' => hash('sha256', $token)]);

    return $token;
}

/**
 * Uma chamada JSON-RPC ao /mcp.
 *
 * @param  array<string, mixed>  $params
 */
function chamarMcp(?string $token, string $metodo = 'tools/list', array $params = []): TestResponse
{
    $cabecalhos = ['Accept' => 'application/json, text/event-stream'];
    if ($token !== null) {
        $cabecalhos['Authorization'] = "Bearer {$token}";
    }

    return test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $metodo, 'params' => $params], $cabecalhos);
}

it('responde com o token certo e lista as 9 tools (RN-03)', function (): void {
    ApoioMcp::usuario();
    $token = tokenMcp();

    $resposta = chamarMcp($token)->assertOk();

    expect(collect($resposta->json('result.tools'))->pluck('name'))->toHaveCount(9)->toContain('listar_grupos', 'criar_rascunho_lancamento');
});

it('recusa sem token, com token errado e com Bearer vazio, sem rodar nenhuma tool (RN-03)', function (?string $token): void {
    ApoioMcp::usuario();
    tokenMcp();
    $item = Item::factory()->create();

    chamarMcp($token, 'tools/call', ['name' => 'listar_itens', 'arguments' => []])
        ->assertUnauthorized()
        ->assertJson(['message' => 'Não autenticado.'])
        ->assertJsonMissing(['nome' => $item->nome]);
})->with([
    'sem token' => [null],
    'token errado' => [str_repeat('a', 64)],
    'vazio' => [''],
]);

it('recusa quando o .env não tem hash de token (nunca aceita "qualquer token")', function (): void {
    ApoioMcp::usuario();
    config(['finances.mcp.token_hash' => '']);

    chamarMcp('')->assertUnauthorized();
    chamarMcp(bin2hex(random_bytes(32)))->assertUnauthorized();
});

it('MCP_USUARIO_EMAIL vazio deixa o MCP desligado (503) (RN-03c)', function (): void {
    $token = tokenMcp();
    config(['finances.mcp.usuario_email' => '']);

    chamarMcp($token)->assertStatus(503)->assertJsonFragment(['message' => 'MCP desligado: defina MCP_USUARIO_EMAIL e rode make mcp-token.']);
});

it('usuário do MCP inexistente ou desativado → 401 mesmo com o token certo (RN-03c)', function (): void {
    $token = tokenMcp();

    config(['finances.mcp.usuario_email' => 'ninguem@finances.local']);
    chamarMcp($token)->assertUnauthorized();

    ApoioMcp::usuario(ativo: false);
    chamarMcp($token)->assertUnauthorized();
});

it('usuário consulta pelo HTTP: criar rascunho dá erro de permissão (RN-03c)', function (): void {
    ApoioMcp::usuario(PapelUsuario::Consulta);
    $token = tokenMcp();

    $resposta = chamarMcp($token, 'tools/call', ['name' => 'criar_rascunho_lancamento', 'arguments' => [
        'idempotency_key' => 'x', 'item_id' => Item::factory()->create()->id, 'tipo_id' => 1,
        'descricao' => 'teste', 'valor' => '1.00', 'data_competencia' => '2026-12-01',
    ]])->assertOk();

    expect($resposta->json('result.isError'))->toBeTrue()
        ->and($resposta->json('result.content.0.text'))->toContain('Sem permissão')
        ->and(Lancamento::query()->count())->toBe(0);
});

it('chamar a tool inexistente aprovar_lancamento dá erro (RN-07, I2)', function (): void {
    ApoioMcp::usuario(PapelUsuario::Admin);
    $token = tokenMcp();
    $rascunho = Lancamento::factory()->create();

    chamarMcp($token, 'tools/call', ['name' => 'aprovar_lancamento', 'arguments' => ['id' => $rascunho->id]])
        ->assertStatus(400)
        ->assertJsonPath('error.message', 'Tool [aprovar_lancamento] not found.');

    expect($rascunho->refresh()->aprovado_por)->toBeNull();
});

it('limita a 60 chamadas por minuto (RN-11)', function (): void {
    ApoioMcp::usuario();
    $token = tokenMcp();

    for ($i = 0; $i < 60; $i++) {
        chamarMcp($token, 'ping')->assertOk();
    }

    chamarMcp($token, 'ping')->assertStatus(429);
});

describe('mcp:gerar-token', function (): void {
    beforeEach(function (): void {
        $this->env = tempnam(sys_get_temp_dir(), 'env-mcp-');
        file_put_contents($this->env, "APP_NAME=Finances\nMCP_USUARIO_EMAIL=mcp@finances.local\nMCP_TOKEN_HASH=\nOUTRA=1\n");
    });

    afterEach(fn () => @unlink($this->env));

    /** Roda o comando e devolve o token (a linha de 64 caracteres hex da saída). */
    function gerarTokenPeloComando(string $env): string
    {
        Artisan::call('mcp:gerar-token', ['--env' => $env]);
        preg_match('/^([0-9a-f]{64})$/m', Artisan::output(), $m);

        return $m[1] ?? throw new RuntimeException('O comando não mostrou o token.');
    }

    it('grava só o hash, troca o anterior e audita sem o token (RN-03b, RN-12)', function (): void {
        $primeiro = gerarTokenPeloComando($this->env);
        $segundo = gerarTokenPeloComando($this->env);
        $conteudo = (string) file_get_contents($this->env);

        expect($primeiro)->not->toBe($segundo)
            ->and($conteudo)->not->toContain($primeiro)
            ->not->toContain($segundo)
            ->toContain('MCP_TOKEN_HASH='.hash('sha256', $segundo))
            ->toContain("APP_NAME=Finances\n")
            ->toContain("OUTRA=1\n")
            ->and(substr_count($conteudo, 'MCP_TOKEN_HASH='))->toBe(1);

        // Só o segundo token vale (o hash do .env é o que o servidor lê).
        config(['finances.mcp.token_hash' => hash('sha256', $segundo)]);
        $mcp = app(UsuarioMcp::class);
        expect($mcp->tokenConfere($segundo))->toBeTrue()
            ->and($mcp->tokenConfere($primeiro))->toBeFalse();

        $auditorias = Auditoria::query()->where('event', 'mcp.token_gerado')->get();
        expect($auditorias)->toHaveCount(2)
            ->and(json_encode($auditorias->toArray()))->not->toContain($segundo)->not->toContain(hash('sha256', $segundo));
    });

    it('acrescenta a linha quando o .env não tem MCP_TOKEN_HASH', function (): void {
        file_put_contents($this->env, "APP_NAME=Finances\n");

        $token = gerarTokenPeloComando($this->env);

        expect((string) file_get_contents($this->env))->toBe("APP_NAME=Finances\nMCP_TOKEN_HASH=".hash('sha256', $token)."\n");
    });

    it('avisa quando o usuário do MCP não existe ou está desativado', function (): void {
        config(['finances.mcp.usuario_email' => 'ninguem@finances.local']);

        Artisan::call('mcp:gerar-token', ['--env' => $this->env]);

        expect(Artisan::output())->toContain('não aponta para um usuário ATIVO');
    });
});

describe('API da tela de Configurações MCP', function (): void {
    it('status mostra usuário e token configurado, nunca o hash (seção 7)', function (PapelUsuario $papel): void {
        $usuarioMcp = ApoioMcp::usuario();
        tokenMcp();
        $hash = (string) config('finances.mcp.token_hash');

        $resposta = entrarComo($papel)->getJson('/api/v1/mcp/status')->assertOk();

        $resposta->assertExactJson(['data' => [
            'ativo' => true,
            'usuario' => ['id' => $usuarioMcp->id, 'name' => $usuarioMcp->name, 'papel' => 'revisor'],
            'token_configurado' => true,
            'url' => rtrim((string) config('app.url'), '/').'/mcp',
        ]]);
        expect($resposta->getContent())->not->toContain($hash);
    })->with([PapelUsuario::Admin, PapelUsuario::Revisor, PapelUsuario::Consulta]);

    it('status desligado quando falta usuário ou token', function (): void {
        config(['finances.mcp.usuario_email' => '', 'finances.mcp.token_hash' => '']);

        entrarComo(PapelUsuario::Admin)->getJson('/api/v1/mcp/status')
            ->assertOk()
            ->assertJsonPath('data.ativo', false)
            ->assertJsonPath('data.usuario', null)
            ->assertJsonPath('data.token_configurado', false);
    });

    it('lacunas: só admin, filtradas por período, mais recentes primeiro (seção 8)', function (): void {
        $usuario = ApoioMcp::usuario();
        $this->travelTo(now()->setDate(2026, 11, 10));
        $antiga = McpLacuna::query()->create(['pergunta' => 'Antiga?', 'user_id' => $usuario->id]);
        $this->travelTo(now()->setDate(2026, 12, 5));
        $nova = McpLacuna::query()->create(['pergunta' => 'Nova?', 'contexto' => 'ctx', 'user_id' => $usuario->id]);

        entrarComo(PapelUsuario::Revisor)->getJson('/api/v1/mcp/lacunas')->assertForbidden();
        entrarComo(PapelUsuario::Consulta)->getJson('/api/v1/mcp/lacunas')->assertForbidden();

        $todas = entrarComo(PapelUsuario::Admin)->getJson('/api/v1/mcp/lacunas')->assertOk();
        expect($todas->json('data.*.id'))->toBe([$nova->id, $antiga->id])
            ->and($todas->json('data.0'))->toMatchArray(['pergunta' => 'Nova?', 'contexto' => 'ctx', 'usuario' => ['id' => $usuario->id, 'name' => $usuario->name]]);

        $dezembro = entrarComo(PapelUsuario::Admin)->getJson('/api/v1/mcp/lacunas?de=2026-12-01&ate=2026-12-31')->assertOk();
        expect($dezembro->json('data.*.id'))->toBe([$nova->id]);
    });

    it('lacunas: recusa período invertido (422)', function (): void {
        entrarComo(PapelUsuario::Admin)->getJson('/api/v1/mcp/lacunas?de=2026-12-31&ate=2026-12-01')->assertUnprocessable();
    });
});

it('o usuário do MCP no seed é revisor e está ativo', function (): void {
    $this->seed();

    $usuario = User::query()->where('email', 'mcp@finances.local')->sole();
    expect($usuario->papel)->toBe(PapelUsuario::Revisor)->and($usuario->ativo)->toBeTrue();
});
