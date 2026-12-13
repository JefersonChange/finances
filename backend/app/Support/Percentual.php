<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * O QUE É: conversão de percentuais do rateio entre texto ("33.33") e centésimos inteiros (3333).
 * POR QUE EXISTE: [Invariante I3] "a soma dá 100" é conferida em centésimos inteiros:
 *   3334 + 3333 + 3333 = 10000. Com float, 33.34 + 33.33 + 33.33 pode dar 99.99999999.
 * QUEM USA: App\Actions\Lancamentos\ValidarRateio.
 * VEJA TAMBÉM: docs/specs/04-lancamentos-e-rateio.md (RN-07, RN-08).
 */
final class Percentual
{
    /** 100,00% em centésimos. */
    public const CEM = 10000;

    /** Até 3 dígitos inteiros e até 2 casas: "100", "50.5", "33.33". */
    public const REGEX = '/^\d{1,3}(\.\d{1,2})?$/';

    public static function emCentesimos(string $percentual): int
    {
        if (preg_match(self::REGEX, $percentual) !== 1) {
            throw new InvalidArgumentException("Percentual inválido: {$percentual}");
        }

        [$inteiro, $casas] = array_pad(explode('.', $percentual), 2, '');

        return ((int) $inteiro * 100) + (int) str_pad($casas, 2, '0');
    }

    /** 3333 → "33.33". */
    public static function deCentesimos(int $centesimos): string
    {
        return intdiv($centesimos, 100).'.'.str_pad((string) ($centesimos % 100), 2, '0', STR_PAD_LEFT);
    }
}
