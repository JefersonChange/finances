<?php

declare(strict_types=1);

namespace App\Http\Requests\Lancamentos;

use App\Models\Lancamento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação da aprovação em lote (`POST /lancamentos/aprovar-lote {ids: [...]}`).
 * POR QUE EXISTE: Spec 04 seção 7 e Spec 09. Limite de 200 ids por chamada para uma requisição
 *   não ficar presa por muito tempo travando linhas.
 * QUEM USA: LancamentoController::aprovarLote.
 */
final class AprovarLoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('aprovar', Lancamento::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        $ids = $this->input('ids');

        return is_array($ids) ? array_values(array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $ids)) : [];
    }
}
