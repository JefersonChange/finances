<?php

declare(strict_types=1);

namespace App\Actions\Itens;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Exceptions\ConflitoException;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: exclui um item SEM lançamentos.
 * POR QUE EXISTE: [Spec 02 RN-04] item com lançamento não é excluído (o histórico perderia o dono);
 *   ele é desativado. [Invariante I3] A FK `lancamentos.item_id ON DELETE RESTRICT` garante isso
 *   também no banco.
 * QUEM USA: ItemController::destroy.
 */
final class ExcluirItem
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Item $item, User $ator): void
    {
        DB::transaction(function () use ($item, $ator): void {
            if ($item->lancamentos()->exists()) {
                throw new ConflitoException('Este item tem lançamentos. Desative-o em vez de excluir.');
            }

            $this->auditoria->executar('item.excluido', $item, $ator, ['antes' => $item->dadosAuditaveis()]);

            $item->delete();
        });
    }
}
