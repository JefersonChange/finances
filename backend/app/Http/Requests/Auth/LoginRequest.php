<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação do corpo de POST /api/v1/login.
 * POR QUE EXISTE: o Controller recebe dados já validados; se algo faltar, o Laravel devolve 422
 *   no formato padrão `{message, errors: {campo: [..]}}`, que o front mapeia nos campos (Spec 13 RN-07).
 * QUEM USA: AuthController::login. O espelho no front é frontend/src/schemas/login.ts.
 * CONCEITOS:
 *   - [Laravel] FormRequest: classe de validação injetada no método do Controller.
 * VEJA TAMBÉM: frontend/src/schemas/login.ts (mesmas regras e mensagens).
 */
final class LoginRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Mensagens em português, iguais às do schema Zod do front.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'password.required' => 'Informe a senha.',
        ];
    }
}
