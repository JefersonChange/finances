<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PapelUsuario;
use App\Models\Funcionario;
use App\Models\User;

/**
 * O QUE É: quem pode fazer o quê com funcionários.
 * POR QUE EXISTE: [Spec 01 RN-05] toda autorização passa por Policy. Esta segue a matriz da
 *   Spec 01 (seção 3): todos leem; só admin cria, edita, exclui e vê o CPF completo (Q01.1, Q01.2).
 * QUEM USA: FuncionarioController (`Gate::authorize`), FuncionarioResource (`verCpfCompleto`).
 * CONCEITOS:
 *   - [Laravel] Policy: classe com um método por ação; o Laravel a encontra pelo nome do model
 *     (Funcionario → FuncionarioPolicy). Negar = 403.
 */
final class FuncionarioPolicy
{
    public function viewAny(User $usuario): bool
    {
        return true;
    }

    public function view(User $usuario, Funcionario $funcionario): bool
    {
        return true;
    }

    public function create(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function update(User $usuario, Funcionario $funcionario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function delete(User $usuario, Funcionario $funcionario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    /** [Spec 01 Q01.2] Os outros papéis veem o CPF mascarado (***.456.789-**). */
    public function verCpfCompleto(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }
}
