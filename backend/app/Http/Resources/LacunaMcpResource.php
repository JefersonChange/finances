<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\McpLacuna;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: uma lacuna do MCP como a TELA a recebe (id, pergunta, contexto, quem, quando).
 * POR QUE EXISTE: [Spec 12, seção 8] tabela de lacunas na tela de Configurações MCP (admin).
 *   Não confundir com os `Mcp*Resource` (app/Mcp/Resources), que são a saída PARA o cliente MCP.
 * QUEM USA: McpController::lacunas.
 * CONCEITOS:
 *   - [Invariante I9] pergunta e contexto já foram gravados mascarados; saem como estão.
 * VEJA TAMBÉM: app/Models/McpLacuna.php.
 *
 * @mixin McpLacuna
 */
final class LacunaMcpResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pergunta' => $this->pergunta,
            'contexto' => $this->contexto,
            'usuario' => $this->whenLoaded('usuario', fn (): array => ['id' => $this->usuario->id, 'name' => $this->usuario->name]),
            'criado_em' => $this->criado_em->toIso8601String(),
        ];
    }
}
