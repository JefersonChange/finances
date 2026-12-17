<?php

declare(strict_types=1);

namespace App\Actions\Itens;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosItem;
use App\Models\Grupo;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: cadastra um item (cartão, curso, carro...).
 * POR QUE EXISTE: Spec 02 RN-01 e RN-02.
 * QUEM USA: ItemController::store, DatabaseSeeder.
 * CONCEITOS:
 *   - Nome duplicado é conferido duas vezes: uma consulta antes (mensagem amigável) e o UNIQUE de
 *     `nome_normalizado` no banco (pega dois cadastros simultâneos que passaram juntos pela consulta).
 * VEJA TAMBÉM: docs/specs/02-itens.md.
 */
final class CriarItem
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(DadosItem $dados, User $ator): Item
    {
        $normalizado = Item::normalizarNome($dados->nome);
        $grupoId = self::grupoId($dados->grupoId);

        if (Item::query()->where('nome_normalizado', $normalizado)->exists()) {
            throw self::duplicado();
        }

        try {
            return DB::transaction(function () use ($dados, $normalizado, $grupoId, $ator): Item {
                $item = Item::create([
                    'nome' => trim($dados->nome),
                    'nome_normalizado' => $normalizado,
                    'descricao' => self::descricao($dados->descricao),
                    'ativo' => $dados->ativo,
                    'grupo_id' => $grupoId,
                ]);

                $this->auditoria->executar('item.criado', $item, $ator, ['depois' => $item->dadosAuditaveis()]);

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::duplicado();
        }
    }

    public static function duplicado(): ValidationException
    {
        return ValidationException::withMessages(['nome' => 'Já existe um item com esse nome.']);
    }

    /**
     * [Spec 16 RN-01] Grupo ausente fica null. Id que não existe vira 422, para o banco
     * não ser a primeira barreira que o usuário vê.
     */
    public static function grupoId(?int $grupoId): ?int
    {
        if ($grupoId === null) {
            return null;
        }

        if (! Grupo::query()->whereKey($grupoId)->exists()) {
            throw ValidationException::withMessages(['grupo_id' => 'Escolha um grupo cadastrado.']);
        }

        return $grupoId;
    }

    /** Descrição só com espaços vira null, para não guardar texto vazio. */
    public static function descricao(?string $descricao): ?string
    {
        $limpa = $descricao === null ? '' : trim($descricao);

        return $limpa === '' ? null : $limpa;
    }
}
