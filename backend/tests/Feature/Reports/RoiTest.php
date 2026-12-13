<?php

declare(strict_types=1);

/*
 * O QUE É: teste da fórmula de ROI em SQL.
 * PROVA: [Invariante I10, Spec 10 RN-05] investimento zero → NULL (sem erro de divisão por zero);
 *   investimento 1000 e retorno 1250 → 0.2500. O resultado sai como STRING (NUMERIC), nunca float.
 */

use App\Reports\Roi;
use Illuminate\Support\Facades\DB;

function roi(string $retorno, string $investimento): ?string
{
    $sql = 'SELECT '.Roi::expressao('r', 'i').' AS roi FROM (SELECT ?::numeric AS r, ?::numeric AS i) AS valores';

    /** @var object{roi: string|null} $linha */
    $linha = DB::selectOne($sql, [$retorno, $investimento]);

    return $linha->roi;
}

it('I10: investimento zero devolve NULL, sem erro', function (): void {
    expect(roi('500.00', '0.00'))->toBeNull();
});

it('I10: investimento 1000 e retorno 1250 dá 0.2500', function (): void {
    expect(roi('1250.00', '1000.00'))->toBe('0.2500');
});

it('ROI negativo quando o retorno é menor que o investimento', function (): void {
    expect(roi('750.00', '1000.00'))->toBe('-0.2500');
});

it('arredonda a 4 casas', function (): void {
    expect(roi('1000.00', '3000.00'))->toBe('-0.6667');
});
