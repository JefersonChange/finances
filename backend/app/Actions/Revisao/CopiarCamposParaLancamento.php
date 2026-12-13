<?php

declare(strict_types=1);

namespace App\Actions\Revisao;

use App\Actions\Lancamentos\AtualizarRascunhoLancamento;
use App\Data\DadosLancamento;
use App\Data\LinhaRateio;
use App\Enums\StatusLancamento;
use App\Exceptions\ConflitoException;
use App\Exceptions\VersaoDesatualizadaException;
use App\Models\Documento;
use App\Models\Rateio;
use App\Models\User;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: copia valor e/ou data conferidos do anexo para o rascunho do lançamento dono.
 * POR QUE EXISTE: [Spec 08 RN-08] [ADR 11] a extração sugere; o tipo NUNCA muda.
 * QUEM USA: RevisaoDocumentoController::copiarParaLancamento.
 */
final class CopiarCamposParaLancamento
{
    public function __construct(private readonly AtualizarRascunhoLancamento $atualizar) {}

    /**
     * @param  list<string>  $quais  subset de valor_total, data_emissao
     * @param  array<string, string|null>  $valores  conferidos na tela (texto decimal / AAAA-MM-DD)
     */
    public function executar(Documento $documento, User $usuario, int $version, array $quais, array $valores): void
    {
        if ($documento->version !== $version) {
            throw new VersaoDesatualizadaException($documento->version, $documento->revisor?->name);
        }

        $lancamento = $documento->lancamento()->first();
        if ($lancamento === null) {
            throw new ConflitoException('Este comprovante não está ligado a um lançamento.');
        }
        if ($lancamento->status !== StatusLancamento::Rascunho) {
            throw new ConflitoException('Só rascunho recebe valor ou data copiados do anexo.');
        }

        $valor = $lancamento->valor;
        $competencia = $lancamento->data_competencia;

        if (in_array('valor_total', $quais, true)) {
            try {
                $valor = Dinheiro::de((string) ($valores['valor_total'] ?? ''));
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['valores.valor_total' => 'Informe um valor total válido antes de copiar.']);
            }
        }
        if (in_array('data_emissao', $quais, true)) {
            $texto = (string) ($valores['data_emissao'] ?? '');
            $data = CarbonImmutable::make($texto);
            if ($data === null || $data->format('Y-m-d') !== $texto) {
                throw ValidationException::withMessages(['valores.data_emissao' => 'Informe a data de emissão (AAAA-MM-DD) antes de copiar.']);
            }
            $competencia = $data;
        }

        /** @var list<LinhaRateio> $rateios */
        $rateios = array_values($lancamento->rateios()->get()->map(
            fn (Rateio $r): LinhaRateio => new LinhaRateio($r->funcionario_id, (string) $r->percentual),
        )->all());

        $this->atualizar->executar($lancamento, new DadosLancamento(
            tipoId: $lancamento->tipo_id,
            descricao: $lancamento->descricao,
            valor: $valor,
            dataCompetencia: $competencia,
            dataPagamento: $lancamento->data_pagamento,
            observacao: $lancamento->observacao,
            rateios: $rateios,
        ), $usuario);
    }
}
