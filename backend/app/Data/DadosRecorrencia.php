<?php

declare(strict_types=1);

namespace App\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * O QUE É: os dados de uma recorrência já validados pelo FormRequest (Spec 09 RN-01).
 * POR QUE EXISTE: a Action não lê o Request (regra só em app/Actions, ADR 8); recebe este objeto.
 * QUEM USA: SalvarRecorrenciaRequest (cria), CriarRecorrencia e AtualizarRecorrencia (recebem).
 */
final readonly class DadosRecorrencia
{
    public function __construct(
        public int $funcionarioId,
        public int $tipoId,
        public string $descricao,
        public Money $valor,
        public int $diaDoMes,
        public CarbonImmutable $inicio,
        public ?CarbonImmutable $fim = null,
        public bool $ativo = true,
    ) {}
}
