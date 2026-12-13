<?php

declare(strict_types=1);

namespace App\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * O QUE É: os dados de um lançamento que entram numa Action (criar ou editar rascunho).
 * POR QUE EXISTE: o mesmo formato serve para todas as portas de entrada (formulário, documento,
 *   MCP, recorrência, ajuste). Cada porta monta um DadosLancamento e chama a MESMA Action.
 * QUEM USA: LancamentoRequest::paraDados(), CriarRascunhoLancamento, AtualizarRascunhoLancamento,
 *   CriarAjusteLancamento.
 * CONCEITOS:
 *   - [Invariante I5] `valor` já chega como Money: ninguém passa float para a Action.
 *   - `origem` NÃO está aqui: quem decide a origem é a Action/porta, nunca o cliente (Spec 04 RN-02).
 */
final readonly class DadosLancamento
{
    /**
     * @param  list<LinhaRateio>  $rateios
     */
    public function __construct(
        public int $tipoId,
        public string $descricao,
        public Money $valor,
        public CarbonImmutable $dataCompetencia,
        public ?CarbonImmutable $dataPagamento = null,
        public ?string $observacao = null,
        public array $rateios = [],
        public ?string $idempotencyKey = null,
        public ?int $documentoId = null,
        // [Spec 09 RN-04] Só o gerador de recorrências preenche: liga o rascunho à recorrência.
        public ?int $recorrenciaId = null,
    ) {}
}
