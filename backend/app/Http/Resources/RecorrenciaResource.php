<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LancamentoRecorrente;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de uma recorrência (Spec 09 seção 7).
 * CONCEITOS: [Invariante I5] valor como string decimal; funcionário só com id e nome (sem CPF).
 *
 * @mixin LancamentoRecorrente
 */
final class RecorrenciaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'funcionario' => ['id' => $this->funcionario->id, 'nome' => $this->funcionario->nome, 'ativo' => $this->funcionario->ativo],
            'tipo' => ['id' => $this->tipo->id, 'nome' => $this->tipo->nome, 'direcao' => $this->tipo->direcao->value],
            'descricao' => $this->descricao,
            'valor' => (string) $this->valor->getAmount(),
            'dia_do_mes' => $this->dia_do_mes,
            'inicio' => $this->inicio->toDateString(),
            'fim' => $this->fim?->toDateString(),
            'ativo' => $this->ativo,
        ];
    }
}
