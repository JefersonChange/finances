<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * O QUE É: normalizador de números lidos de documentos para texto decimal com ponto.
 * POR QUE EXISTE: [Spec 06 RN-20] [Invariante I5] valores extraídos são strings "1234.56", nunca
 *   float. O XML já usa ponto ("1234.50"); PDF e modelo usam o formato brasileiro ("1.234,56").
 * QUEM USA: extratores (App\Extracao), Spec 07 (modelo local).
 */
final class Decimal
{
    /** "1.234,56" | "1234.56" | "R$ 10" → "1234.56" com 2 casas; inválido → null. */
    public static function dinheiro(?string $texto): ?string
    {
        $limpo = self::limpar($texto);

        return $limpo === null ? null : self::comEscala($limpo, 2);
    }

    /** Quantidade ou valor unitário (até 4 casas), sem zeros à direita desnecessários. */
    public static function quantidade(?string $texto): ?string
    {
        $limpo = self::limpar($texto);
        if ($limpo === null) {
            return null;
        }
        $valor = self::comEscala($limpo, 4);

        return $valor === null ? null : (rtrim(rtrim($valor, '0'), '.') ?: '0');
    }

    private static function limpar(?string $texto): ?string
    {
        if ($texto === null) {
            return null;
        }
        $t = (string) preg_replace('/[^0-9,.\-]/', '', $texto);
        if ($t === '' || $t === '-') {
            return null;
        }
        // Formato brasileiro: tem vírgula decimal → pontos são milhar.
        if (str_contains($t, ',')) {
            $t = str_replace(['.', ','], ['', '.'], $t);
        }

        return $t;
    }

    /** @param  int<0, max>  $casas */
    private static function comEscala(string $numero, int $casas): ?string
    {
        try {
            return (string) BigDecimal::of($numero)->toScale($casas, RoundingMode::HalfUp);
        } catch (MathException) {
            return null;
        }
    }
}
