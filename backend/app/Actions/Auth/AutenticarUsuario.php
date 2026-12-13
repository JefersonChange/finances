<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: a operação de negócio "entrar no sistema com e-mail e senha".
 * POR QUE EXISTE: concentra as regras de login da Spec 01 num lugar só: limite de tentativas
 *   (RN-08) e bloqueio de usuário desativado (RN-06). O Controller só traduz HTTP ↔ Action.
 * QUEM USA: App\Http\Controllers\Api\V1\AuthController::login.
 * CONCEITOS:
 *   - [Laravel] Action: uma classe = uma operação de negócio, com um método público `executar`.
 *   - [Laravel] RateLimiter: contador com expiração (no Redis) usado para limitar tentativas.
 *   - [Laravel] Guard "web": autenticação por sessão/cookie, que é o que o Sanctum usa no modo SPA.
 * VEJA TAMBÉM: docs/specs/01-autenticacao-e-papeis.md (RN-01, RN-06, RN-08), docs/adr/0008-spa-sanctum-cookie.md.
 */
final class AutenticarUsuario
{
    /** [Spec 01 RN-08] 5 tentativas por minuto por e-mail + IP. */
    private const MAX_TENTATIVAS = 5;

    private const JANELA_SEGUNDOS = 60;

    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /**
     * Confere as credenciais e abre a sessão. Devolve o usuário autenticado.
     *
     * @throws ValidationException quando as credenciais estão erradas (vira 422)
     * @throws ThrottleRequestsException quando passou do limite de tentativas (vira 429)
     */
    public function executar(string $email, string $senha, string $ip): User
    {
        // E-mail normalizado na chave: "Ana@X.com" e "ana@x.com " contam como a mesma pessoa.
        $chave = 'login:'.Str::lower(trim($email)).'|'.$ip;

        if (RateLimiter::tooManyAttempts($chave, self::MAX_TENTATIVAS)) {
            throw new ThrottleRequestsException(
                'Muitas tentativas de login. Tente de novo em '.RateLimiter::availableIn($chave).' segundos.',
            );
        }

        // [Spec 01 RN-06] `ativo => true` entra na própria consulta de credenciais. Usuário
        // desativado recebe a MESMA mensagem de senha errada: não revelamos quais e-mails existem.
        $credenciais = ['email' => trim($email), 'password' => $senha, 'ativo' => true];

        if (! $this->guard()->attempt($credenciais)) {
            RateLimiter::hit($chave, self::JANELA_SEGUNDOS);

            // [Spec 01 RN-09] Falha de login registrada sem a senha digitada (só o e-mail tentado).
            $this->auditoria->executar('auth.login_falhou', null, null, [
                'email' => Str::lower(trim($email)),
                'ip' => $ip,
            ]);

            throw ValidationException::withMessages([
                'email' => 'E-mail ou senha incorretos.',
            ]);
        }

        RateLimiter::clear($chave);

        /** @var User $usuario */
        $usuario = $this->guard()->user();

        $this->auditoria->executar('auth.login', $usuario, $usuario, ['ip' => $ip]);

        return $usuario;
    }

    private function guard(): StatefulGuard
    {
        // Sempre o guard de sessão: no modo SPA o Sanctum autentica pelo cookie dessa sessão.
        return Auth::guard('web');
    }
}
