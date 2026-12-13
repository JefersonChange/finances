<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\PapelUsuario;
use App\Exceptions\ConflitoException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: o admin edita um usuário: nome, e-mail, papel, ativo e (opcionalmente) a senha.
 * POR QUE EXISTE: Spec 01 RN-06, RN-07 e RN-12.
 * QUEM USA: UsuarioController::update.
 * CONCEITOS:
 *   - [RN-07] O sistema nunca fica sem admin ativo: desativar ou rebaixar o ÚLTIMO admin ativo → 409.
 *     As linhas dos admins são travadas (`lockForUpdate`) para dois admins não se rebaixarem ao
 *     mesmo tempo, cada um achando que o outro continuaria admin.
 *   - [RN-06] Desativar revoga o acesso na hora: o middleware GarantirUsuarioAtivo devolve 401 na
 *     próxima requisição dessa pessoa, e os tokens de API dela (Sanctum) são apagados aqui. Se ela
 *     for o usuário do MCP (MCP_USUARIO_EMAIL), o MCP também passa a recusar tudo na hora
 *     (Spec 12 RN-03c, app/Mcp/UsuarioMcp.php).
 *   - [RN-12] Sem "esqueci a senha" na v1: o admin define uma senha nova, e isso é auditado
 *     (o fato, nunca a senha).
 */
final class AtualizarUsuario
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(
        User $usuario,
        string $nome,
        string $email,
        PapelUsuario $papel,
        bool $ativo,
        ?string $novaSenha,
        User $admin,
    ): User {
        $email = mb_strtolower(trim($email));

        if (User::query()->where('email', $email)->whereKeyNot($usuario->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'Já existe um usuário com este e-mail.']);
        }

        return DB::transaction(function () use ($usuario, $nome, $email, $papel, $ativo, $novaSenha, $admin): User {
            $adminsAtivos = User::query()
                ->where('papel', PapelUsuario::Admin)
                ->where('ativo', true)
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $deixaDeSerAdminAtivo = in_array($usuario->id, $adminsAtivos, true)
                && ($papel !== PapelUsuario::Admin || ! $ativo);

            if ($deixaDeSerAdminAtivo && count($adminsAtivos) === 1) {
                throw new ConflitoException('Este é o último admin ativo. Promova outra pessoa a admin antes.');
            }

            $antes = $usuario->only(['name', 'email', 'papel', 'ativo']);

            $usuario->fill([
                'name' => trim($nome),
                'email' => $email,
                'papel' => $papel,
                'ativo' => $ativo,
            ]);

            if ($novaSenha !== null) {
                $usuario->password = $novaSenha; // o cast `hashed` aplica o hash
            }

            $usuario->save();

            if (! $ativo) {
                $usuario->tokens()->delete();
            }

            $this->auditoria->executar('usuario.atualizado', $usuario, $admin, [
                'antes' => $antes,
                'depois' => $usuario->only(['name', 'email', 'papel', 'ativo']),
            ]);

            if ($novaSenha !== null) {
                $this->auditoria->executar('usuario.senha_redefinida', $usuario, $admin);
            }

            return $usuario;
        });
    }
}
