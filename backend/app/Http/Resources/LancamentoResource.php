<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Lancamento;
use App\Models\ParteRateio;
use App\Models\PeriodoFechado;
use App\Models\Rateio;
use App\Support\Dinheiro;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de um lançamento, com tipo e rateio.
 * POR QUE EXISTE: Spec 04 seção 7.
 * QUEM USA: LancamentoController.
 * CONCEITOS:
 *   - [Invariante I5] `valor` e `valor_parte` saem como STRING ("123.45"); o front converte para
 *     centavos inteiros. Percentual também é string ("33.33").
 *   - `direcao` vem do tipo (Spec 03 RN-06): repetida aqui só para a tela não precisar procurar.
 *   - `valor_parte` vem da view partes_rateio (RN-11): já com a sobra de centavos resolvida.
 *   - [Laravel] whenLoaded(): só inclui a relação se o Controller a carregou (evita consultas extras).
 *
 * @mixin Lancamento
 */
final class LancamentoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => new TipoLancamentoResource($this->whenLoaded('tipo')),
            'direcao' => $this->relationLoaded('tipo') ? $this->tipo->direcao->value : null,
            'descricao' => $this->descricao,
            'valor' => Dinheiro::paraString($this->valor),
            'data_competencia' => $this->data_competencia->toDateString(),
            'data_pagamento' => $this->data_pagamento?->toDateString(),
            'observacao' => $this->observacao,
            'origem' => $this->origem->value,
            'status' => $this->status->value,
            // [Spec 10 RN-16] A tela decide entre "Desaprovar" (mês aberto) e "Ajustar" (fechado).
            'mes_fechado' => $this->mesFechado($request),
            'documentos' => $this->whenLoaded('documentos', fn (): array => $this->documentos->map(
                fn ($d): array => [
                    'id' => $d->id,
                    'nome_original' => $d->nome_original,
                    'status' => $d->status->value,
                    'erro' => $d->erro,
                ],
            )->all()),
            'ajusta_lancamento_id' => $this->ajusta_lancamento_id,
            'criado_por' => $this->criado_por,
            'aprovado_por' => $this->aprovado_por,
            'aprovado_em' => $this->aprovado_em?->toIso8601String(),
            'rejeitado_por' => $this->rejeitado_por,
            'rejeitado_em' => $this->rejeitado_em?->toIso8601String(),
            'motivo_rejeicao' => $this->motivo_rejeicao,
            'desaprovado_por' => $this->desaprovado_por,
            'desaprovado_em' => $this->desaprovado_em?->toIso8601String(),
            'motivo_desaprovacao' => $this->motivo_desaprovacao,
            'rateios' => $this->whenLoaded('rateios', fn (): array => $this->linhasDoRateio()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function linhasDoRateio(): array
    {
        $partes = $this->relationLoaded('partes')
            ? $this->partes->keyBy('funcionario_id')
            : collect();

        return array_values($this->rateios
            ->sortBy('funcionario_id')
            ->map(function (Rateio $rateio) use ($partes): array {
                /** @var ParteRateio|null $parte */
                $parte = $partes->get($rateio->funcionario_id);

                return [
                    'funcionario_id' => $rateio->funcionario_id,
                    'funcionario_nome' => $rateio->relationLoaded('funcionario') ? $rateio->funcionario->nome : null,
                    'percentual' => $rateio->percentual,
                    'valor_parte' => $parte !== null ? Dinheiro::paraString($parte->valor_parte) : null,
                ];
            })
            ->all());
    }

    /**
     * O mês de competência está fechado? A lista de meses fechados é lida UMA vez por requisição
     * (guardada nos atributos do Request): uma página com 100 lançamentos faz 1 consulta, não 100.
     */
    private function mesFechado(Request $request): bool
    {
        $fechados = $request->attributes->get('meses_fechados');

        if (! is_array($fechados)) {
            $fechados = PeriodoFechado::query()->toBase()->pluck('competencia')
                ->map(fn (mixed $data): string => substr(is_string($data) ? $data : '', 0, 7))
                ->all();
            $request->attributes->set('meses_fechados', $fechados);
        }

        return in_array($this->data_competencia->format('Y-m'), $fechados, true);
    }
}
