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

use App\Http\Controllers\Api\V1\AuditoriaController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DocumentoController;
use App\Http\Controllers\Api\V1\GrupoController;
use App\Http\Controllers\Api\V1\ItemController;
use App\Http\Controllers\Api\V1\LancamentoController;
use App\Http\Controllers\Api\V1\McpController;
use App\Http\Controllers\Api\V1\PeriodoFechadoController;
use App\Http\Controllers\Api\V1\RelatorioController;
use App\Http\Controllers\Api\V1\RevisaoDocumentoController;
use App\Http\Controllers\Api\V1\TipoLancamentoController;
use App\Http\Controllers\Api\V1\UsuarioController;
use App\Http\Middleware\GarantirUsuarioAtivo;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Antes do login o front chama GET /sanctum/csrf-cookie (rota registrada pelo Sanctum).
    Route::post('login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', GarantirUsuarioAtivo::class])->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        // [Spec 02] Itens (ADR 12). `apiResource` cria index/store/show/update/destroy. O parâmetro
        // da rota se chama {item} (o Laravel tira o "s" de "itens" errado, então dizemos o nome).
        Route::apiResource('itens', ItemController::class)->parameters(['itens' => 'item']);
        // [Spec 16] Grupos do item. O parâmetro se chama {grupo}. O MCP só lista (I2: sem tool de excluir).
        Route::apiResource('grupos', GrupoController::class)->parameters(['grupos' => 'grupo']);
        Route::get('itens/{item}/linha-do-tempo', [ItemController::class, 'linhaDoTempo'])
            ->name('itens.linha-do-tempo');

        // [Spec 03] Tipos de lançamento. O parâmetro da rota se chama {tipo}.
        Route::apiResource('tipos-lancamento', TipoLancamentoController::class)
            ->parameters(['tipos-lancamento' => 'tipo']);

        // [Spec 04] Lançamentos. A rota do lote vem ANTES do apiResource, senão "aprovar-lote"
        // seria lido como o {lancamento} de `lancamentos/{lancamento}`.
        Route::post('lancamentos/aprovar-lote', [LancamentoController::class, 'aprovarLote'])->name('lancamentos.aprovar-lote');
        Route::apiResource('lancamentos', LancamentoController::class);
        Route::prefix('lancamentos/{lancamento}')->name('lancamentos.')->group(function (): void {
            // Uma rota por transição de status (ADR 1). O nome da rota é usado pelo MotivoRequest.
            Route::post('aprovar', [LancamentoController::class, 'aprovar'])->name('aprovar');
            Route::post('rejeitar', [LancamentoController::class, 'rejeitar'])->name('rejeitar');
            Route::post('desaprovar', [LancamentoController::class, 'desaprovar'])->name('desaprovar');
            Route::post('ajustar', [LancamentoController::class, 'ajustar'])->name('ajustar');
            Route::post('documentos', [DocumentoController::class, 'storeNoLancamento'])->name('documentos.store');
        });

        // [Spec 01] Gestão de usuários e auditoria (só admin; as Policies conferem).
        // Spec 05: documentos. `status` antes do {documento} para não ser lido como id.
        Route::get('documentos/status', [DocumentoController::class, 'status'])->name('documentos.status');
        Route::apiResource('documentos', DocumentoController::class)->only(['index', 'store', 'show', 'destroy']);
        Route::post('documentos/{documento}/reprocessar', [DocumentoController::class, 'reprocessar'])->name('documentos.reprocessar');
        Route::post('documentos/{documento}/reabrir', [DocumentoController::class, 'reabrir'])->name('documentos.reabrir');
        // [Spec 05 RN-05] Arquivo: sessão + assinatura temporária (relativa) + Policy.
        Route::get('documentos/{documento}/arquivo/{pagina}', [DocumentoController::class, 'arquivo'])
            ->whereNumber('pagina')
            ->middleware('signed:relative')
            ->name('documentos.arquivo');

        // Spec 08: revisão lado a lado.
        Route::prefix('documentos/{documento}/revisao')->name('documentos.revisao.')->group(function (): void {
            Route::post('iniciar', [RevisaoDocumentoController::class, 'iniciar'])->name('iniciar');
            Route::post('batimento', [RevisaoDocumentoController::class, 'batimento'])->name('batimento');
            Route::post('liberar', [RevisaoDocumentoController::class, 'liberar'])->name('liberar');
            Route::put('/', [RevisaoDocumentoController::class, 'salvar'])->name('salvar');
            Route::post('aprovar', [RevisaoDocumentoController::class, 'aprovar'])->name('aprovar');
            Route::post('copiar-para-lancamento', [RevisaoDocumentoController::class, 'copiarParaLancamento'])->name('copiar-para-lancamento');
            Route::post('rejeitar', [RevisaoDocumentoController::class, 'rejeitar'])->name('rejeitar');
        });

        // [Spec 10] Relatórios, Dashboard e fechamento de mês. Todos aceitam ?formato=csv.
        Route::prefix('relatorios')->name('relatorios.')->group(function (): void {
            Route::get('resumo', [RelatorioController::class, 'resumo'])->name('resumo');
            Route::get('evolucao/{item}', [RelatorioController::class, 'evolucao'])->name('evolucao');
            Route::get('ranking', [RelatorioController::class, 'ranking'])->name('ranking');
            Route::get('totais-por-tipo', [RelatorioController::class, 'totaisPorTipo'])->name('totais-por-tipo');
        });
        Route::get('dashboard', [RelatorioController::class, 'dashboard'])->name('dashboard');
        Route::get('periodos-fechados/pendencias', [PeriodoFechadoController::class, 'pendencias'])->name('periodos-fechados.pendencias');
        Route::get('periodos-fechados', [PeriodoFechadoController::class, 'index'])->name('periodos-fechados.index');
        Route::post('periodos-fechados', [PeriodoFechadoController::class, 'store'])->name('periodos-fechados.store');

        Route::apiResource('usuarios', UsuarioController::class)->only(['index', 'store', 'update']);
        Route::get('auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');

        // [Spec 12, seção 7] Tela de Configurações MCP. Não há rota de token: ele é gerado na máquina.
        Route::get('mcp/status', [McpController::class, 'status'])->name('mcp.status');
        Route::get('mcp/lacunas', [McpController::class, 'lacunas'])->name('mcp.lacunas');
    });
});
