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
