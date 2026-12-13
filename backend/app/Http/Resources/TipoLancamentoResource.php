<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TipoLancamento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de um tipo de lançamento.
 * POR QUE EXISTE: Spec 03 seção 7. `nome_normalizado` é detalhe interno e não sai.
 * QUEM USA: TipoLancamentoController, LancamentoResource (tipo embutido).
 *
 * @mixin TipoLancamento
 */
final class TipoLancamentoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'direcao' => $this->direcao->value,
            'descricao' => $this->descricao,
            'ativo' => $this->ativo,
        ];
    }
}
