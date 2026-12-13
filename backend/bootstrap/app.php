<?php

declare(strict_types=1);

/*
 * O QUE É: configuração central da aplicação (rotas, middlewares, exceções).
 * VEJA TAMBÉM: docs/adr/0008-spa-sanctum-cookie.md, docs/backend/ARQUITETURA.md.
 */

use Illuminate\Database\QueryException;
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

        // [Invariante I7] [Spec 10 RN-15] O trigger `bloquear_mes_fechado` recusou a mudança
        // (SQLSTATE P0007). Acontece quando o mês fechou ENTRE a checagem da Action e a gravação:
        // para quem chamou é o mesmo 409 que a Action daria.
        $exceptions->render(function (QueryException $e, Request $request) {
            if ($e->getCode() !== 'P0007') {
                return null;
            }

            return response()->json([
                'message' => 'O mês de competência está fechado. Para corrigir, use Ajustar no lançamento original.',
            ], 409);
        });
    })->create();
