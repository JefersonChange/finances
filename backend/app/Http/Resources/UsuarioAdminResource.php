<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de um usuário na tela de Usuários (só admin).
 * POR QUE EXISTE: o admin precisa ver se a conta está ativa. O UsuarioResource (`/me`) mantém o
 *   contrato enxuto da Spec 01 seção 7 (`{id, name, email, papel}`) e não muda.
 * QUEM USA: UsuarioController.
 *
 * @mixin User
 */
final class UsuarioAdminResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'papel' => $this->papel->value,
            'ativo' => $this->ativo,
        ];
    }
}
