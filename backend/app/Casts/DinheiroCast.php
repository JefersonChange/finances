<?php

declare(strict_types=1);

namespace App\Casts;

use App\Support\Dinheiro;
use Brick\Money\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * O QUE É: cast do Eloquent que transforma a coluna NUMERIC(14,2) em Brick\Money\Money e volta.
 * POR QUE EXISTE: [Invariante I5] o PDO do Postgres entrega NUMERIC como string ("123.45"), e
 *   este cast leva essa string direto para Money, sem passar por float em nenhum momento.
 * QUEM USA: Lancamento::$valor, ParteRateio::$valor_parte.
 * CONCEITOS:
 *   - [Laravel] Custom cast: `get()` roda ao LER o atributo, `set()` ao GRAVAR.
 * VEJA TAMBÉM: app/Support/Dinheiro.php.
 *
 * @implements CastsAttributes<Money, mixed>  (set aceita mixed para recusar, em tempo de execução, um float atribuído por engano)
 */
final class DinheiroCast implements CastsAttributes
{
    /** @param  array<string, mixed>  $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            // Nunca deveria acontecer com NUMERIC no Postgres; se acontecer, é bug e precisa aparecer.
            throw new InvalidArgumentException("Coluna de dinheiro {$key} não veio como string.");
        }

        return Dinheiro::de($value);
    }

    /** @param  array<string, mixed>  $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! $value instanceof Money) {
            throw new InvalidArgumentException("Atribua um Brick\\Money\\Money a {$key} (nunca float ou string solta).");
        }

        return Dinheiro::paraString($value);
    }
}
