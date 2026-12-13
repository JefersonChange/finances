<?php

declare(strict_types=1);

namespace App\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * O QUE É: um lançamento montado pelo revisor na tela de revisão (Spec 08 RN-06).
 * POR QUE EXISTE: a Action AprovarDocumento recebe dados já validados e tipados, sem saber de HTTP.
 */
final readonly class LancamentoDaRevisao
{
    /**
     * @param  list<LinhaRateio>  $rateios
     * @param  list<int>  $itensIndices  itens da nota cobertos por este lançamento (modos "por item"/"agrupado")
     */
    public function __construct(
        public int $tipoId,
        public string $descricao,
        public Money $valor,
        public CarbonImmutable $dataCompetencia,
        public array $rateios,
        public array $itensIndices = [],
    ) {}
}
