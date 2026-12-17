<?php

declare(strict_types=1);

namespace App\Http\Requests\Grupos;

use App\Data\DadosGrupo;
use App\Models\Grupo;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação de criar (POST) ou editar (PATCH) um grupo.
 * POR QUE EXISTE: Spec 16 RN-03 e RN-04. O schema Zod `schemaGrupo` espelha estas regras.
 * QUEM USA: GrupoController::store e ::update.
 * CONCEITOS:
 *   - Nome duplicado é conferido na Action (nome normalizado), não aqui.
 *   - [Decisão] PATCH recebe o grupo completo, como nos outros cadastros.
 */
final class SalvarGrupoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $grupo = $this->route('grupo');

        return $grupo instanceof Grupo
            ? (bool) $this->user()?->can('update', $grupo)
            : (bool) $this->user()?->can('create', Grupo::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'min:3', 'max:80'],
            'cor' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nome.min' => 'O nome precisa ter pelo menos 3 caracteres.',
            'nome.max' => 'O nome pode ter no máximo 80 caracteres.',
            'cor.regex' => 'Use uma cor hexadecimal, como #1D4ED8.',
        ];
    }

    public function paraDados(): DadosGrupo
    {
        return new DadosGrupo(
            nome: $this->string('nome')->toString(),
            cor: $this->string('cor')->toString(),
        );
    }
}
