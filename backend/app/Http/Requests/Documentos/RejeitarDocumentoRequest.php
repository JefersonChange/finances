<?php

declare(strict_types=1);

namespace App\Http\Requests\Documentos;

use App\Actions\Lancamentos\ValidarMotivo;
use App\Models\Documento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação de rejeitar (revisor/admin) e reabrir (admin) um documento.
 * POR QUE EXISTE: Spec 08 RN-11 e Spec 05 RN-11: motivo de 3 a 500 caracteres. A permissão vem do
 *   nome da rota (`documentos.revisao.rejeitar` → revisar; `documentos.reabrir` → reabrir).
 */
final class RejeitarDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $documento = $this->route('documento');
        $habilidade = str_ends_with((string) $this->route()?->getName(), 'reabrir') ? 'reabrir' : 'revisar';

        return $documento instanceof Documento && (bool) $this->user()?->can($habilidade, $documento);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'version' => ['sometimes', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'min:'.ValidarMotivo::MINIMO, 'max:'.ValidarMotivo::MAXIMO],
        ];
    }
}
