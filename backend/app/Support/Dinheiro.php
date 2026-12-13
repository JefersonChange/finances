<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\RoundingMode;
use Brick\Money\Money;
use InvalidArgumentException;

/**
 * O QUE É: conversões de dinheiro entre o texto que chega/sai pela API ("123.45") e o objeto
 *   Brick\Money\Money usado no PHP.
 * POR QUE EXISTE: [Invariante I5] dinheiro nunca é float. `0.1 + 0.2` em float dá
 *   0.30000000000000004; em Money dá exatamente 0.30.
 * QUEM USA: DinheiroCast, FormRequests (via Data), Actions de lançamento.
 * CONCEITOS:
 *   - Brick\Money: guarda o valor como número decimal exato + moeda (BRL).
 *   - No JSON, dinheiro é STRING ("123.45"), nunca número: um parser JSON pode virar float.
 * VEJA TAMBÉM: app/Casts/DinheiroCast.php, docs/specs/04-lancamentos-e-rateio.md (RN-12).
 */
final class Dinheiro
{
    public const MOEDA = 'BRL';

    /**
     * Formato aceito na entrada: dígitos, ponto opcional e até 2 casas. Com sinal só se permitido.
     * Exemplos válidos: "10", "10.5", "10.50", "-50.00" (este só para ajuste).
     */
    public const REGEX_POSITIVO = '/^\d{1,12}(\.\d{1,2})?$/';

    public const REGEX_COM_SINAL = '/^-?\d{1,12}(\.\d{1,2})?$/';

    public static function de(string $valor): Money
    {
        if (preg_match(self::REGEX_COM_SINAL, $valor) !== 1) {
            throw new InvalidArgumentException("Valor monetário inválido: {$valor}");
        }

        return Money::of($valor, self::MOEDA, roundingMode: RoundingMode::Unnecessary);
    }

    /** Money → "123.45" (sempre 2 casas, ponto como separador). */
    public static function paraString(Money $valor): string
    {
        return (string) $valor->getAmount();
    }
}
