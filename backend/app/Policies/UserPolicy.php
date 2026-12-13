<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PapelUsuario;
use App\Models\User;

/**
 * O QUE É: quem pode gerenciar usuários do sistema.
 * POR QUE EXISTE: matriz da Spec 01 (seção 3) e RN-03: só admin lista, cria e edita usuários.
 *   Não existe exclusão: usuário é desativado (o histórico de "quem aprovou" precisa dele).
 * QUEM USA: UsuarioController.
 */
final class UserPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function create(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function update(User $usuario, User $alvo): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }
}
