<?php

declare(strict_types=1);

/*
 * O QUE É: configuração central da aplicação (rotas, middlewares, exceções).
 * VEJA TAMBÉM: docs/adr/0008-spa-sanctum-cookie.md, docs/backend/ARQUITETURA.md.
 */

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // [Laravel] statefulApi(): requisições vindas dos domínios em SANCTUM_STATEFUL_DOMAINS (a SPA)
        // ganham sessão por cookie e proteção CSRF nas rotas /api. [Decisão] ADR 8: cookie HttpOnly
        // em vez de token no localStorage, que qualquer script injetado na página conseguiria ler.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
