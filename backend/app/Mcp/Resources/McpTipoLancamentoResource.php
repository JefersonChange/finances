<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Models\TipoLancamento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: o formato de um tipo de lançamento na saída do MCP: `id`, `nome`, `direcao`, `ativo`.
 * POR QUE EXISTE: [Spec 11 RN-08] minimização: só o que o modelo precisa para escolher o `tipo_id`
 *   de um rascunho (a direção diz se é custo ou retorno; inativo não aceita lançamento novo).
 * QUEM USA: a tool ListarTiposLancamento.
 * VEJA TAMBÉM: McpItemResource.php.
 *
 * @mixin TipoLancamento
 */
final class McpTipoLancamentoResource extends JsonResource
{
    /** @return array{id: int, nome: string, direcao: string, ativo: bool} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'direcao' => $this->direcao->value,
            'ativo' => $this->ativo,
        ];
    }
}
