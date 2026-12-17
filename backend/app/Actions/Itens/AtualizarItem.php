<?php

declare(strict_types=1);

namespace App\Actions\Itens;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosItem;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: edita nome, descrição, situação (ativo) e o grupo opcional de um item.
 * POR QUE EXISTE: Spec 02 RN-01, RN-02 e RN-05 (desativar em vez de excluir quem tem lançamentos).
 * QUEM USA: ItemController::update.
 * CONCEITOS:
 *   - Renomear não mexe em meses fechados: o snapshot guarda o nome da época (Spec 02 seção 9).
 */
final class AtualizarItem
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Item $item, DadosItem $dados, User $ator): Item
    {
        $normalizado = Item::normalizarNome($dados->nome);
        $grupoId = CriarItem::grupoId($dados->grupoId);

        $duplicado = Item::query()
            ->where('nome_normalizado', $normalizado)
            ->whereKeyNot($item->id)
            ->exists();

        if ($duplicado) {
            throw CriarItem::duplicado();
        }

        try {
            return DB::transaction(function () use ($item, $dados, $normalizado, $grupoId, $ator): Item {
                $antes = $item->dadosAuditaveis();

                $item->fill([
                    'nome' => trim($dados->nome),
                    'nome_normalizado' => $normalizado,
                    'descricao' => CriarItem::descricao($dados->descricao),
                    'ativo' => $dados->ativo,
                    'grupo_id' => $grupoId,
                ])->save();

                $this->auditoria->executar('item.atualizado', $item, $ator, [
                    'antes' => $antes,
                    'depois' => $item->dadosAuditaveis(),
                ]);

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            throw CriarItem::duplicado();
        }
    }
}
