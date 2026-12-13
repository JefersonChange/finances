<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Models\Lancamento;
use App\Support\Dinheiro;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: o formato de um lançamento na saída do MCP.
 * POR QUE EXISTE: [Spec 11 RN-08] [Invariante I9] minimização: sem `observacao` (texto livre que
 *   pode ter dados de terceiros), sem documentos, sem quem aprovou. Só o que responde "quanto,
 *   quando, em qual item, de que tipo e em que situação".
 * QUEM USA: a tool ConsultarLancamentos (formato completo) e ListarPendenciasRevisao (`resumido`).
 * CONCEITOS:
 *   - [Invariante I5] [Spec 12 RN-05] `valor` sai como string decimal ("123.45"), nunca float.
 *   - Espera `item` e `tipo` carregados (eager loading na tool) para não fazer uma consulta por linha.
 * VEJA TAMBÉM: app/Http/Resources/LancamentoResource.php (a versão da API, com mais campos).
 *
 * @mixin Lancamento
 */
final class McpLancamentoResource extends JsonResource
{
    /**
     * @return array{id: int, item: array{id: int, nome: string}, descricao: string, tipo: string, direcao: string, valor: string, data_competencia: string, status: string, origem: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item' => ['id' => $this->item->id, 'nome' => $this->item->nome],
            'descricao' => $this->descricao,
            'tipo' => $this->tipo->nome,
            'direcao' => $this->tipo->direcao->value,
            'valor' => Dinheiro::paraString($this->valor),
            'data_competencia' => $this->data_competencia->toDateString(),
            'status' => $this->status->value,
            'origem' => $this->origem->value,
        ];
    }

    /**
     * [Spec 12 RN-04] Formato curto da lista de pendências: `{id, descricao, valor, origem}`.
     *
     * @return array{id: int, descricao: string, valor: string, origem: string}
     */
    public static function resumido(Lancamento $lancamento): array
    {
        return [
            'id' => $lancamento->id,
            'descricao' => $lancamento->descricao,
            'valor' => Dinheiro::paraString($lancamento->valor),
            'origem' => $lancamento->origem->value,
        ];
    }
}
