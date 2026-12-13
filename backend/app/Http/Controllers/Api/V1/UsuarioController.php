<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Usuarios\AtualizarUsuario;
use App\Actions\Usuarios\CriarUsuario;
use App\Http\Controllers\Controller;
use App\Http\Requests\Usuarios\SalvarUsuarioRequest;
use App\Http\Resources\UsuarioAdminResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * O QUE É: gestão de usuários pelo admin (`/api/v1/usuarios`).
 * POR QUE EXISTE: Spec 01 RN-03, RN-06, RN-07 e RN-12. Não existe DELETE: usuário é desativado.
 * QUEM USA: a SPA (tela de Usuários, F2).
 */
final class UsuarioController extends Controller
{
    /** GET /usuarios → 200 (admin). */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        return UsuarioAdminResource::collection(User::query()->orderBy('name')->get());
    }

    /** POST /usuarios → 201 · 422 · 403. */
    public function store(SalvarUsuarioRequest $request, CriarUsuario $criar): JsonResponse
    {
        $usuario = $criar->executar(
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->senha() ?? '',
            $request->papel(),
            $this->usuario($request),
        );

        return (new UsuarioAdminResource($usuario))->response()->setStatusCode(201);
    }

    /** PATCH /usuarios/{id} → 200 · 409 (último admin) · 422 · 403. */
    public function update(SalvarUsuarioRequest $request, User $usuario, AtualizarUsuario $atualizar): UsuarioAdminResource
    {
        return new UsuarioAdminResource($atualizar->executar(
            $usuario,
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->papel(),
            $request->boolean('ativo'),
            $request->senha(),
            $this->usuario($request),
        ));
    }

    private function usuario(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
