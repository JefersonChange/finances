<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de um item na API da SPA.
 * POR QUE EXISTE: Spec 02 seção 7. Decide, campo a campo, o que sai.
 * QUEM USA: ItemController, LancamentoResource (item do lançamento).
 * CONCEITOS:
 *   - O MCP NÃO usa esta classe: terá o McpItemResource (só id, nome e ativo, Spec 12).
 *
 * @mixin Item
 */
final class ItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'ativo' => $this->ativo,
            'grupo_id' => $this->grupo_id,
            'grupo' => $this->grupo === null ? null : new GrupoResource($this->grupo),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
