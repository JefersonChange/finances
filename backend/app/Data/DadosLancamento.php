<?php

declare(strict_types=1);

namespace App\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * O QUE É: os dados de um lançamento que entram numa Action (criar ou editar rascunho).
 * POR QUE EXISTE: o mesmo formato serve para todas as portas de entrada (formulário, MCP,
 *   ajuste). Cada porta monta um DadosLancamento e chama a MESMA Action. [ADR 11]
 *   documento não cria lançamento.
 * QUEM USA: LancamentoRequest::paraDados(), CriarRascunhoLancamento, AtualizarRascunhoLancamento,
 *   CriarAjusteLancamento.
 * CONCEITOS:
 *   - [Invariante I5] `valor` já chega como Money: ninguém passa float para a Action.
 *   - `origem` NÃO está aqui: quem decide a origem é a Action/porta, nunca o cliente (Spec 04 RN-02).
 *   - [Invariante I3] `itemId` é obrigatório: todo lançamento pertence a um item (ADR 12).
 */
final readonly class DadosLancamento
{
    public function __construct(
        public int $itemId,
        public int $tipoId,
        public string $descricao,
        public Money $valor,
        public CarbonImmutable $dataCompetencia,
        public ?CarbonImmutable $dataPagamento = null,
        public ?string $observacao = null,
        public ?string $idempotencyKey = null,
    ) {}
}
