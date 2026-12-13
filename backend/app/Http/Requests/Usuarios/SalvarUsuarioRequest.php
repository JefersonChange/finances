<?php

declare(strict_types=1);

namespace App\Http\Requests\Usuarios;

use App\Enums\PapelUsuario;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * O QUE É: validação para o admin criar (POST) ou editar (PATCH) um usuário.
 * POR QUE EXISTE: Spec 01 RN-03, RN-04 e RN-12.
 * QUEM USA: UsuarioController::store e ::update.
 * CONCEITOS:
 *   - Na criação a senha é obrigatória; na edição é opcional (preencher = redefinir, RN-12).
 *   - Senha mínima de 12 caracteres, a mesma do comando usuarios:criar-admin.
 */
final class SalvarUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $alvo = $this->route('usuario');

        return $alvo instanceof User
            ? (bool) $this->user()?->can('update', $alvo)
            : (bool) $this->user()?->can('create', User::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $alvo = $this->route('usuario');
        $editando = $alvo instanceof User;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($editando ? $alvo->id : null),
            ],
            'papel' => ['required', Rule::in(PapelUsuario::valores())],
            'ativo' => [$editando ? 'required' : 'sometimes', 'boolean'],
            'password' => [$editando ? 'nullable' : 'required', 'string', 'min:12', 'max:255'],
        ];
    }

    public function papel(): PapelUsuario
    {
        return $this->enum('papel', PapelUsuario::class) ?? PapelUsuario::Consulta;
    }

    public function senha(): ?string
    {
        return $this->filled('password') ? $this->string('password')->toString() : null;
    }
}
