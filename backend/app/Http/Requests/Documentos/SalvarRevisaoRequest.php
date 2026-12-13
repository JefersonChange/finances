<?php

declare(strict_types=1);

namespace App\Http\Requests\Documentos;

use App\Models\Documento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação do "Salvar rascunho" da revisão (Spec 08 RN-09).
 * POR QUE EXISTE: o rascunho guarda o formulário como está (pode estar incompleto); só exigimos a
 *   version (lock otimista) e que `dados` seja um objeto.
 */
final class SalvarRevisaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $documento = $this->route('documento');

        return $documento instanceof Documento && (bool) $this->user()?->can('revisar', $documento);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'dados' => ['present', 'array'],
        ];
    }
}
