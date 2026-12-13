<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: o formato JSON de um usuário nas respostas da API.
 * POR QUE EXISTE: escolher campo a campo o que sai. Se amanhã alguém acrescentar uma coluna
 *   sensível em `users`, ela não vaza sozinha para o front.
 * QUEM USA: AuthController (login e /me). O tipo espelho no front é `Usuario` em src/types/usuario.ts.
 * CONCEITOS:
 *   - [Laravel] API Resource: transforma um Model em array/JSON.
 * VEJA TAMBÉM: docs/specs/01-autenticacao-e-papeis.md (seção 7).
 *
 * @mixin User
 */
final class UsuarioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'papel' => $this->papel->value,
        ];
    }
}
