<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Auth\EncerrarSessao;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * O QUE É: middleware que derruba a sessão de um usuário que foi desativado.
 * POR QUE EXISTE: [Spec 01 RN-06] desativar alguém precisa valer NA HORA, não só no próximo login.
 *   Como a sessão é guardada no Redis, a forma mais simples é conferir `ativo` a cada requisição
 *   autenticada (o usuário já é carregado do banco pelo guard; não há consulta extra).
 * QUEM USA: grupo de rotas autenticadas em routes/api.php.
 * CONCEITOS:
 *   - [Laravel] Middleware: código que roda antes (e/ou depois) do Controller, como um filtro.
 * VEJA TAMBÉM: app/Actions/Auth/EncerrarSessao.php, docs/specs/01-autenticacao-e-papeis.md.
 */
final class GarantirUsuarioAtivo
{
    public function __construct(private readonly EncerrarSessao $encerrar) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof User && ! $usuario->ativo) {
            if ($request->hasSession()) {
                $this->encerrar->executar($request->session());
            }

            // Vira 401 em JSON; o front leva para o login (Spec 13 RN-06).
            throw new AuthenticationException('Usuário desativado.');
        }

        return $next($request);
    }
}
