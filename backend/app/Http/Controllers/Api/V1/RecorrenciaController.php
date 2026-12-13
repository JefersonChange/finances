<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Recorrencias\AtualizarRecorrencia;
use App\Actions\Recorrencias\CriarRecorrencia;
use App\Actions\Recorrencias\ExcluirRecorrencia;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recorrencias\SalvarRecorrenciaRequest;
use App\Http\Resources\RecorrenciaResource;
use App\Models\LancamentoRecorrente;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * O QUE É: CRUD de recorrências (Spec 09 seção 7).
 * POR QUE EXISTE: aba "Cadastro" da RecorrenciasView. A aprovação em lote usa a rota de
 *   lançamentos (`POST /lancamentos/aprovar-lote`, Spec 04), não esta.
 * QUEM USA: frontend/src/views/recorrencias/RecorrenciasView.vue.
 */
final class RecorrenciaController extends Controller
{
    /** GET /recorrencias → todas (ativas primeiro). */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', LancamentoRecorrente::class);

        $recorrencias = LancamentoRecorrente::query()
            ->with(['funcionario', 'tipo'])
            ->orderByDesc('ativo')
            ->orderBy('dia_do_mes')
            ->orderBy('id')
            ->get();

        return RecorrenciaResource::collection($recorrencias);
    }

    /** POST /recorrencias → 201 · 422 · 403. */
    public function store(SalvarRecorrenciaRequest $request, CriarRecorrencia $criar): JsonResponse
    {
        $recorrencia = $criar->executar($request->paraDados(), $this->usuario($request));

        return (new RecorrenciaResource($recorrencia->load(['funcionario', 'tipo'])))->response()->setStatusCode(201);
    }

    /** PATCH /recorrencias/{id} → 200 · 422 · 403. */
    public function update(SalvarRecorrenciaRequest $request, LancamentoRecorrente $recorrencia, AtualizarRecorrencia $atualizar): RecorrenciaResource
    {
        $recorrencia = $atualizar->executar($recorrencia, $request->paraDados(), $this->usuario($request));

        return new RecorrenciaResource($recorrencia->load(['funcionario', 'tipo']));
    }

    /** DELETE /recorrencias/{id} → 204 · 409 (já gerou lançamentos) · 403. */
    public function destroy(Request $request, LancamentoRecorrente $recorrencia, ExcluirRecorrencia $excluir): Response
    {
        Gate::authorize('delete', $recorrencia);

        $excluir->executar($recorrencia, $this->usuario($request));

        return response()->noContent();
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();

        return $usuario instanceof User ? $usuario : throw new LogicException('Rota protegida por auth:sanctum.');
    }
}
