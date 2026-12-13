<?php

declare(strict_types=1);

/*
 * O QUE É: rotas da API REST consumida pela SPA. Todas ficam em /api/v1/... (Spec 00, seção 7).
 * POR QUE "v1": se um dia o formato mudar de forma incompatível, a v2 nasce ao lado sem quebrar a v1.
 * CONCEITOS:
 *   - [Laravel] Route::prefix/middleware/group: aplica prefixo e filtros a várias rotas de uma vez.
 *   - auth:sanctum: aceita a sessão por cookie da SPA (modo stateful, ADR 8).
 * VEJA TAMBÉM: bootstrap/app.php (statefulApi), docs/specs/01-autenticacao-e-papeis.md.
 */

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Middleware\GarantirUsuarioAtivo;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Antes do login o front chama GET /sanctum/csrf-cookie (rota registrada pelo Sanctum).
    Route::post('login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', GarantirUsuarioAtivo::class])->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
    });
});
