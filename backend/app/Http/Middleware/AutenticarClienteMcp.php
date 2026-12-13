<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Mcp\UsuarioMcp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * O QUE É: a porta de entrada do /mcp: confere o token e define em nome de quem o MCP age.
 * POR QUE EXISTE: [Spec 12 RN-03, RN-03c] Q12.4: MCP só local, com um token fixo cujo hash fica no
 *   .env. Nenhuma tool roda sem passar por aqui.
 * QUEM USA: routes/ai.php (rota POST /mcp).
 * CONCEITOS:
 *   - MCP_USUARIO_EMAIL vazio → 503 "MCP desligado" (o servidor existe, mas está desligado).
 *   - Sem token, token errado, ou usuário inexistente/desativado → 401 com a MESMA mensagem: quem
 *     tenta não descobre qual das condições falhou.
 *   - [Laravel] Auth::setUser: o usuário vale só para esta requisição (não há sessão nem cookie).
 *     As tools leem com `$request->user()` e as Policies funcionam como na API.
 * VEJA TAMBÉM: app/Mcp/UsuarioMcp.php, tests/Feature/Mcp/AutenticacaoMcpTest.php.
 */
final class AutenticarClienteMcp
{
    public function __construct(private readonly UsuarioMcp $usuarioMcp) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->usuarioMcp->ligado()) {
            return response()->json(['message' => 'MCP desligado: defina MCP_USUARIO_EMAIL e rode make mcp-token.'], 503);
        }

        $usuario = $this->usuarioMcp->tokenConfere($request->bearerToken()) ? $this->usuarioMcp->usuario() : null;

        if ($usuario === null) {
            return response()->json(['message' => 'Não autenticado.'], 401)
                ->header('WWW-Authenticate', 'Bearer');
        }

        Auth::setUser($usuario);

        return $next($request);
    }
}
