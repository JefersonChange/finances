<?php

declare(strict_types=1);

/*
 * O QUE É: configuração global do Pest.
 * CONCEITOS:
 *   - pest()->extend(TestCase)->use(RefreshDatabase): todo teste em Feature/ recebe o app Laravel
 *     e um banco limpo (as migrations rodam uma vez e cada teste roda dentro de uma transação desfeita no fim).
 *   - Testes em Unit/ e Arch/ não sobem o Laravel: são mais rápidos e testam código puro.
 * VEJA TAMBÉM: phpunit.xml (banco finances_testing), docs/specs/14-infraestrutura-e-qualidade.md.
 */

use App\Enums\PapelUsuario;
use App\Models\PeriodoFechado;
use App\Models\User;
use App\Reports\SnapshotPeriodo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Cabeçalhos que fazem uma requisição de teste parecer vir da SPA (localhost:5173).
 * Sem eles, o Sanctum não liga a sessão por cookie nas rotas /api (modo stateful, ADR 8).
 *
 * @return array<string, string>
 */
function cabecalhosDaSpa(): array
{
    return [
        'Origin' => 'http://localhost:5173',
        'Referer' => 'http://localhost:5173/',
        'Accept' => 'application/json',
    ];
}

/**
 * Faz as próximas requisições do teste como um usuário logado pela SPA.
 * Aceita um papel (cria um usuário novo com ele) ou um usuário pronto.
 *
 * Exemplo: entrarComo(PapelUsuario::Revisor)->postJson('/api/v1/lancamentos', [...]);
 */
function entrarComo(PapelUsuario|User $quem): TestCase
{
    $usuario = $quem instanceof User ? $quem : User::factory()->create(['papel' => $quem]);

    // O guard do Sanctum guarda o usuário da primeira requisição do teste. Esquecer os guards
    // permite trocar de usuário no meio de um teste (ex.: revisor tenta, depois admin faz).
    app('auth')->forgetGuards();

    return test()->actingAs($usuario, 'web')->withHeaders(cabecalhosDaSpa());
}

/**
 * Marca um mês como fechado direto no banco. Na F1 ainda não existe a ação de fechar (F5,
 * Spec 10); os testes das regras que dependem de mês fechado usam este atalho.
 */
function fecharMes(string $competencia): PeriodoFechado
{
    return PeriodoFechado::create([
        'competencia' => CarbonImmutable::parse($competencia)->startOfMonth()->toDateString(),
        'fechado_por' => User::factory()->admin()->create()->id,
        'fechado_em' => now(),
        // Snapshot de verdade (Spec 10 RN-13): assim o invariantes:verificar continua OK nos testes.
        'snapshot' => $snapshot = app(SnapshotPeriodo::class)->calcular(CarbonImmutable::parse($competencia)),
        'snapshot_hash' => SnapshotPeriodo::hash($snapshot),
    ]);
}
