<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\AutenticarUsuario;
use App\Actions\Auth\EncerrarSessao;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * O QUE É: endpoints de login, logout e "quem sou eu" da SPA.
 * POR QUE EXISTE: porta de entrada HTTP da Spec 01. É um Controller fino: recebe o pedido,
 *   chama a Action e devolve um Resource. Nenhuma regra de negócio mora aqui.
 * QUEM USA: frontend/src/services/api/auth.ts.
 * CONCEITOS:
 *   - [Laravel] Injeção de dependência no método: o Laravel cria LoginRequest (já validado)
 *     e as Actions para nós.
 *   - [Laravel] session()->regenerate(): novo id de sessão após o login, contra "session fixation"
 *     (alguém que plantou um id de sessão antes do login não herda a sessão autenticada).
 * VEJA TAMBÉM: app/Actions/Auth/, docs/specs/01-autenticacao-e-papeis.md (seção 7), docs/adr/0008-spa-sanctum-cookie.md.
 */
final class AuthController extends Controller
{
    /** POST /api/v1/login → 200 UsuarioResource · 422 credenciais · 429 limite. */
    public function login(LoginRequest $request, AutenticarUsuario $autenticar): UsuarioResource
    {
        $usuario = $autenticar->executar(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            (string) $request->ip(),
        );

        $request->session()->regenerate();

        // [Spec 01 RN-01] A resposta traz só os dados do usuário. Nenhum token no corpo:
        // a autenticação segue pelo cookie HttpOnly da sessão (ADR 8).
        return new UsuarioResource($usuario);
    }

    /** POST /api/v1/logout → 204. */
    public function logout(Request $request, EncerrarSessao $encerrar): Response
    {
        $encerrar->executar($request->session());

        return response()->noContent();
    }

    /** GET /api/v1/me → 200 UsuarioResource · 401 sem sessão. */
    public function me(Request $request): UsuarioResource
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return new UsuarioResource($usuario);
    }
}
