<?php

declare(strict_types=1);

namespace App\Actions\Itens;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosItem;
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

        if (Item::query()->where('nome_normalizado', $normalizado)->exists()) {
            throw self::duplicado();
        }

        try {
            return DB::transaction(function () use ($dados, $normalizado, $ator): Item {
                $item = Item::create([
                    'nome' => trim($dados->nome),
                    'nome_normalizado' => $normalizado,
                    'descricao' => self::descricao($dados->descricao),
                    'ativo' => $dados->ativo,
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

    /** Descrição só com espaços vira null, para não guardar texto vazio. */
    public static function descricao(?string $descricao): ?string
    {
        $limpa = $descricao === null ? '' : trim($descricao);

        return $limpa === '' ? null : $limpa;
    }
}
