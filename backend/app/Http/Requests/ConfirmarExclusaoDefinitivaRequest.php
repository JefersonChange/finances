<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Grupo;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: o corpo do DELETE de item ou grupo: a pessoa precisa marcar que entendeu.
 * POR QUE EXISTE: Spec 02 RN-04 / Spec 16 RN-07. A exclusão apaga lançamentos e comprovantes.
 *   Sem `confirmado`, um clique errado ou um DELETE pela API não apaga nada.
 * QUEM USA: ItemController::destroy, GrupoController::destroy.
 * CONCEITOS:
 *   - [Laravel] DELETE pode ter corpo JSON. O front manda `{ "confirmado": true }` depois do checkbox.
 */
final class ConfirmarExclusaoDefinitivaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');
        if ($item instanceof Item) {
            return (bool) $this->user()?->can('delete', $item);
        }

        $grupo = $this->route('grupo');
        if ($grupo instanceof Grupo) {
            return (bool) $this->user()?->can('delete', $grupo);
        }

        return false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'confirmado' => ['required', 'accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'confirmado.accepted' => 'Marque que entendeu: a exclusão é definitiva e esses dados não voltam.',
        ];
    }
}
