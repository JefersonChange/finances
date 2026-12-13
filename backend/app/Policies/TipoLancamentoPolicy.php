<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PapelUsuario;
use App\Models\TipoLancamento;
use App\Models\User;

/**
 * O QUE É: quem pode fazer o quê com tipos de lançamento.
 * POR QUE EXISTE: matriz da Spec 01 (seção 3): todos leem; só admin cria, edita e exclui (Q01.1).
 * QUEM USA: TipoLancamentoController.
 */
final class TipoLancamentoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return true;
    }

    public function view(User $usuario, TipoLancamento $tipo): bool
    {
        return true;
    }

    public function create(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function update(User $usuario, TipoLancamento $tipo): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function delete(User $usuario, TipoLancamento $tipo): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }
}
