<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Grupo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de um grupo na API da SPA.
 * POR QUE EXISTE: Spec 16 seção 7. `nome_normalizado` fica de fora: é detalhe do banco.
 * QUEM USA: GrupoController, ItemResource.
 *
 * @mixin Grupo
 */
final class GrupoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'cor' => $this->cor,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
