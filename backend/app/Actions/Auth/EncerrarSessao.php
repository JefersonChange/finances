<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;

/**
 * O QUE É: a operação "sair do sistema".
 * POR QUE EXISTE: sair não é só esquecer o usuário: a sessão inteira é invalidada e o token CSRF
 *   trocado, para que um cookie antigo copiado de algum lugar não sirva para mais nada.
 * QUEM USA: AuthController::logout e o middleware GarantirUsuarioAtivo (usuário desativado).
 * CONCEITOS:
 *   - [Laravel] Session::invalidate(): apaga os dados da sessão e gera um novo id.
 *   - [Laravel] Session::regenerateToken(): novo token CSRF.
 * VEJA TAMBÉM: docs/specs/01-autenticacao-e-papeis.md (RN-01, RN-06).
 */
final class EncerrarSessao
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Session $sessao): void
    {
        $usuario = Auth::guard('web')->user();

        if ($usuario instanceof User) {
            // [Spec 01 RN-09] Registrado ANTES de sair, enquanto ainda sabemos quem é.
            $this->auditoria->executar('auth.logout', $usuario, $usuario);
        }

        Auth::guard('web')->logout();
        $sessao->invalidate();
        $sessao->regenerateToken();
    }
}
