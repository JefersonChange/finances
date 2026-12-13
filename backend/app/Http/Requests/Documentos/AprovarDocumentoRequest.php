<?php

declare(strict_types=1);

namespace App\Http\Requests\Documentos;

use App\Models\Documento;
use App\Support\Dinheiro;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação de "Conferir anexo" na revisão (Spec 08 RN-10, ADR 11).
 * POR QUE EXISTE: só campos fiscais. Tipo e lançamentos NÃO entram aqui.
 */
final class AprovarDocumentoRequest extends FormRequest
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
            'campos' => ['required', 'array'],
            'campos.*' => ['nullable', 'string', 'max:255'],
            'campos.valor_total' => ['required', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'campos.valor_total.regex' => 'Use até 2 casas decimais com ponto, por exemplo "123.45".',
        ];
    }

    /** @return array<string, string|null> */
    public function campos(): array
    {
        $campos = [];
        foreach ((array) $this->input('campos', []) as $nome => $valor) {
            $campos[(string) $nome] = is_string($valor) && $valor !== '' ? $valor : null;
        }

        return $campos;
    }
}
