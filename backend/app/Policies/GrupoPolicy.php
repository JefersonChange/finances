<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PapelUsuario;
use App\Models\Grupo;
use App\Models\User;

/**
 * O QUE É: quem pode ver, criar, editar e excluir grupos.
 * POR QUE EXISTE: [Spec 16 RN-05] todo papel lê (o formulário do item e o MCP precisam da lista);
 *   só o admin cria, edita e exclui. O MCP não tem tool de excluir ([Invariante I2]).
 * QUEM USA: GrupoController, ListarGrupos, SalvarGrupoRequest.
 */
final class GrupoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return true;
    }

    public function view(User $usuario, Grupo $grupo): bool
    {
        return true;
    }

    public function create(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function update(User $usuario, Grupo $grupo): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function delete(User $usuario, Grupo $grupo): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }
}
