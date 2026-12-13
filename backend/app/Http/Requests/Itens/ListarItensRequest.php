<?php

declare(strict_types=1);

namespace App\Http\Requests\Itens;

use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação dos filtros da lista de itens (query string).
 * POR QUE EXISTE: Spec 02 RN-06.
 * QUEM USA: ItemController::index.
 */
final class ListarItensRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nome' => ['nullable', 'string', 'max:150'],
            'ativo' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** @return array{nome: string|null, ativo: bool|null} */
    public function filtros(): array
    {
        return [
            'nome' => $this->filled('nome') ? $this->string('nome')->toString() : null,
            'ativo' => $this->filled('ativo') ? $this->boolean('ativo') : null,
        ];
    }

    public function porPagina(): int
    {
        return $this->filled('per_page') ? $this->integer('per_page') : 25;
    }
}
