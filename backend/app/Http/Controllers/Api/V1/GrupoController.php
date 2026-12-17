<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Grupos\AtualizarGrupo;
use App\Actions\Grupos\CriarGrupo;
use App\Actions\Grupos\ExcluirGrupo;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmarExclusaoDefinitivaRequest;
use App\Http\Requests\Grupos\SalvarGrupoRequest;
use App\Http\Resources\GrupoResource;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * O QUE É: endpoints REST de grupos (`/api/v1/grupos`).
 * POR QUE EXISTE: Spec 16. Cadastro completo na SPA. O MCP só lista (tool `listar_grupos`).
 * QUEM USA: a SPA (GruposView e o formulário de item).
 */
final class GrupoController extends Controller
{
    /** GET /grupos → 200, sem paginação (são poucos). */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Grupo::class);

        return GrupoResource::collection(Grupo::query()->orderBy('nome')->get());
    }

    /** GET /grupos/{id} → 200 · 404. */
    public function show(Grupo $grupo): GrupoResource
    {
        Gate::authorize('view', $grupo);

        return new GrupoResource($grupo);
    }

    /** POST /grupos → 201 · 422 · 403. */
    public function store(SalvarGrupoRequest $request, CriarGrupo $criar): JsonResponse
    {
        $grupo = $criar->executar($request->paraDados(), $this->usuario($request));

        return (new GrupoResource($grupo))->response()->setStatusCode(201);
    }

    /** PATCH /grupos/{id} → 200 · 422 · 403. Nome e cor, os dois. */
    public function update(SalvarGrupoRequest $request, Grupo $grupo, AtualizarGrupo $atualizar): GrupoResource
    {
        return new GrupoResource($atualizar->executar($grupo, $request->paraDados(), $this->usuario($request)));
    }

    /** DELETE /grupos/{id} → 204 · 422 sem confirmação · 409 se algum item está em mês fechado · 403. */
    public function destroy(ConfirmarExclusaoDefinitivaRequest $request, Grupo $grupo, ExcluirGrupo $excluir): Response
    {
        Gate::authorize('delete', $grupo);

        $excluir->executar($grupo, $this->usuario($request), $request->boolean('confirmado'));

        return response()->noContent();
    }

    private function usuario(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
