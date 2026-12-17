<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Models\Grupo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: o formato de um grupo na saída do MCP: `id`, `nome` e `cor`.
 * POR QUE EXISTE: [Spec 12] o modelo precisa reconhecer a classificação do item. A cor sai em
 *   hexadecimal porque é assim que está no banco. Sem datas: não ajudam a responder.
 * QUEM USA: a tool ListarGrupos.
 * VEJA TAMBÉM: McpItemResource.php, docs/specs/16-grupos.md.
 *
 * @mixin Grupo
 */
final class McpGrupoResource extends JsonResource
{
    /** @return array{id: int, nome: string, cor: string} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'cor' => $this->cor,
        ];
    }
}
