<?php

declare(strict_types=1);

namespace App\Http\Requests\Documentos;

use App\Models\Documento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação do envio de UM arquivo (Spec 05 RN-01, RN-02).
 * POR QUE EXISTE: tamanho máximo aqui; o FORMATO é conferido pelo conteúdo na Action
 *   (EnviarDocumento), porque a extensão e o MIME informados pelo navegador podem mentir.
 * CONCEITOS: o front envia os arquivos em paralelo, um por requisição, para ter progresso individual.
 */
final class EnviarDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Documento::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'arquivo' => ['required', 'file', 'max:'.config()->integer('finances.documentos.tamanho_maximo_kb')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'arquivo.max' => 'O arquivo pode ter no máximo 20 MB.',
        ];
    }
}
