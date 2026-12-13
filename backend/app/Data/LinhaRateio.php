<?php

declare(strict_types=1);

namespace App\Data;

/**
 * O QUE É: uma linha de rateio recebida na entrada: funcionário + percentual em texto ("33.33").
 * POR QUE EXISTE: as Actions recebem objetos tipados em vez de arrays soltos; o PHPStan confere
 *   os tipos e quem lê sabe exatamente quais campos existem.
 * QUEM USA: DadosLancamento, ValidarRateio.
 * CONCEITOS:
 *   - `readonly`: depois de criado, o objeto não muda (sem surpresa no meio da Action).
 */
final readonly class LinhaRateio
{
    public function __construct(
        public int $funcionarioId,
        public string $percentual,
    ) {}
}
