<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\PapelUsuario;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: a operação "cadastrar um usuário do sistema".
 * POR QUE EXISTE: [Spec 01 RN-03] não há cadastro público; usuários nascem pelo comando
 *   usuarios:criar-admin (primeiro admin), pelo seeder de desenvolvimento e, a partir da F1,
 *   pela tela de Usuários do admin. Os três caminhos chamam esta mesma Action.
 * QUEM USA: App\Console\Commands\CriarAdmin, Database\Seeders\DatabaseSeeder, UsuarioController::store.
 * CONCEITOS:
 *   - A senha é guardada com hash pelo cast `hashed` do Model User (nunca em texto puro).
 * VEJA TAMBÉM: docs/specs/01-autenticacao-e-papeis.md.
 */
final class CriarUsuario
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /**
     * @param  User|null  $ator  quem criou; null no comando do primeiro admin e no seeder
     */
    public function executar(string $nome, string $email, string $senha, PapelUsuario $papel, ?User $ator = null): User
    {
        return DB::transaction(function () use ($nome, $email, $senha, $papel, $ator): User {
            $usuario = User::create([
                'name' => trim($nome),
                // E-mail sempre minúsculo: "Ana@X.com" e "ana@x.com" não podem virar duas contas.
                'email' => mb_strtolower(trim($email)),
                'password' => $senha,
                'papel' => $papel,
                'ativo' => true,
            ]);

            // [Spec 01 RN-09] A senha nunca vai para a auditoria (RegistrarAuditoria também a remove).
            $this->auditoria->executar('usuario.criado', $usuario, $ator, [
                'depois' => $usuario->only(['name', 'email', 'papel', 'ativo']),
            ]);

            return $usuario;
        });
    }
}
