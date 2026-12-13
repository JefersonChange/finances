<?php

declare(strict_types=1);

namespace App\Http\Requests\Documentos;

use App\Models\Documento;
use App\Support\Dinheiro;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * O QUE É: validação de copiar valor/data do anexo para o rascunho (Spec 08 RN-08).
 */
final class CopiarParaLancamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $documento = $this->route('documento');

        return $documento instanceof Documento && (bool) $this->user()?->can('revisar', $documento);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'campos' => ['required', 'array', 'min:1'],
            'campos.*' => ['required', 'string', Rule::in(['valor_total', 'data_emissao'])],
            'valores' => ['required', 'array'],
            'valores.valor_total' => ['nullable', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
            'valores.data_emissao' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return list<string> */
    public function quais(): array
    {
        $bruto = $this->validated('campos');
        $campos = [];
        foreach (is_array($bruto) ? $bruto : [] as $item) {
            if (is_string($item)) {
                $campos[] = $item;
            }
        }

        return array_values(array_unique($campos));
    }

    /** @return array<string, string|null> */
    public function valores(): array
    {
        /** @var array<string, string|null> $valores */
        $valores = $this->validated('valores');

        return $valores;
    }
}
