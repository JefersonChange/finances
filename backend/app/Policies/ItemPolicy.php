<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PapelUsuario;
use App\Models\Item;
use App\Models\User;

/**
 * O QUE É: quem pode fazer o quê com itens.
 * POR QUE EXISTE: [Spec 01 RN-05] toda autorização passa por Policy. Esta segue a matriz da
 *   Spec 01 (seção 3): todos leem; só admin cria, edita e exclui (Q01.1).
 * QUEM USA: ItemController (`Gate::authorize`), SalvarItemRequest.
 * CONCEITOS:
 *   - [Laravel] Policy: classe com um método por ação; o Laravel a encontra pelo nome do model
 *     (Item → ItemPolicy). Negar = 403.
 */
final class ItemPolicy
{
    public function viewAny(User $usuario): bool
    {
        return true;
    }

    public function view(User $usuario, Item $item): bool
    {
        return true;
    }

    public function create(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function update(User $usuario, Item $item): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function delete(User $usuario, Item $item): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }
}
