<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de um registro de auditoria para a tela de Auditoria (admin).
 * POR QUE EXISTE: Spec 01 RN-09 e seção 7.
 * QUEM USA: AuditoriaController.
 *
 * @mixin Auditoria
 */
final class AuditoriaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $causer = $this->causer;

        return [
            'id' => $this->id,
            'acao' => $this->event,
            'alvo_tipo' => $this->subject_type,
            'alvo_id' => $this->subject_id,
            'causer' => $causer instanceof User
                ? ['id' => $causer->id, 'name' => $causer->name]
                : null,
            'propriedades' => $this->properties?->toArray() ?? [],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
