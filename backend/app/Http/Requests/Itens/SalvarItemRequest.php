<?php

declare(strict_types=1);

namespace App\Http\Requests\Itens;

use App\Data\DadosItem;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação de entrada para criar (POST) ou editar (PATCH) um item.
 * POR QUE EXISTE: Spec 02 RN-01. O schema Zod do front (`schemas/item.ts`) espelha estas regras.
 * QUEM USA: ItemController::store e ::update.
 * CONCEITOS:
 *   - Nome duplicado é conferido na Action (precisa do nome normalizado), não aqui.
 *   - [Decisão] PATCH recebe o item completo, como nos outros cadastros.
 */
final class SalvarItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof Item
            ? (bool) $this->user()?->can('update', $item)
            : (bool) $this->user()?->can('create', Item::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'min:3', 'max:150'],
            'descricao' => ['nullable', 'string', 'max:500'],
            'ativo' => ['sometimes', 'boolean'],
            // [Spec 16 RN-01] Ausente ou null = item sem grupo.
            'grupo_id' => ['nullable', 'integer', 'exists:grupos,id'],
        ];
    }

    public function paraDados(): DadosItem
    {
        return new DadosItem(
            nome: $this->string('nome')->toString(),
            descricao: $this->filled('descricao') ? $this->string('descricao')->toString() : null,
            ativo: $this->has('ativo') ? $this->boolean('ativo') : true,
            grupoId: $this->filled('grupo_id') ? $this->integer('grupo_id') : null,
        );
    }
}
