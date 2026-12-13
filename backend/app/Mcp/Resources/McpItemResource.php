<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: o formato de um item na saída do MCP: só `id`, `nome` e `ativo`.
 * POR QUE EXISTE: [Spec 11 RN-08] [Invariante I9] minimização na origem: o MCP recebe só os campos
 *   escolhidos aqui. A `descricao` do item fica de fora (texto livre que o modelo não precisa).
 *   [Spec 12 RN-13] O item sai pelo nome completo: item não é pessoa e não tem CPF.
 * QUEM USA: as tools ListarItens, ConsultarLancamentos, ResumoItem.
 * CONCEITOS:
 *   - [Laravel] API Resource: transforma um model num array. Nomes `Mcp*` separam a saída do MCP da
 *     saída da API (ItemResource), que pode ter mais campos.
 * VEJA TAMBÉM: app/Mcp/Tools/FerramentaMcp.php (onde a saída passa pelo PiiMasker).
 *
 * @mixin Item
 */
final class McpItemResource extends JsonResource
{
    /** @return array{id: int, nome: string, ativo: bool} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'ativo' => $this->ativo,
        ];
    }
}
