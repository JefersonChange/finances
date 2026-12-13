<?php

declare(strict_types=1);

use App\Http\Middleware\AutenticarClienteMcp;
use App\Mcp\Servers\FinancesServer;
use Laravel\Mcp\Facades\Mcp;

/*
 * O QUE É: as rotas do servidor MCP (o pacote laravel/mcp carrega este arquivo sozinho).
 * POR QUE EXISTE: [Spec 12 RN-01] Q12.2: HTTP (streamable) em /mcp para o cliente local e `stdio`
 *   para desenvolvimento dentro do container.
 * QUEM USA: o cliente MCP local (Claude Code, Claude Desktop...).
 * CONCEITOS:
 *   - [Laravel] Mcp::web registra POST /mcp (GET e DELETE respondem 405, como pede o protocolo).
 *     A rota NÃO está no grupo `web` nem `api`: sem sessão, sem cookie, sem CSRF.
 *   - Ordem dos middlewares: primeiro o limite de taxa (vale também para tentativas com token
 *     errado, freando quem tenta adivinhar), depois o token (RN-03) e o usuário (RN-03c).
 *   - [Spec 12 RN-03a] A porta só é publicada em 127.0.0.1 (docker-compose.yml): nada de rede local.
 *   - stdio: `docker compose exec -T backend php artisan mcp:start finances`.
 * VEJA TAMBÉM: app/Mcp/Servers/FinancesServer.php, app/Http/Middleware/AutenticarClienteMcp.php.
 */
Mcp::web('/mcp', FinancesServer::class)
    ->middleware(['throttle:mcp', AutenticarClienteMcp::class])
    ->name('mcp');

Mcp::local('finances', FinancesServer::class);
