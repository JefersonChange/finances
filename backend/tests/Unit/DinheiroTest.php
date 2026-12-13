<?php

declare(strict_types=1);

/*
 * O QUE É: testes das conversões de dinheiro.
 * PROVA: [Invariante I5] nada passa por float.
 */

use App\Support\Dinheiro;

it('I5: "0.10" + "0.20" dá exatamente "0.30" (em float daria 0.30000000000000004)', function (): void {
    $soma = Dinheiro::de('0.10')->plus(Dinheiro::de('0.20'));

    expect(Dinheiro::paraString($soma))->toBe('0.30');
});

it('normaliza para 2 casas', function (): void {
    expect(Dinheiro::paraString(Dinheiro::de('10')))->toBe('10.00')
        ->and(Dinheiro::paraString(Dinheiro::de('10.5')))->toBe('10.50')
        ->and(Dinheiro::paraString(Dinheiro::de('-50.00')))->toBe('-50.00');
});

it('recusa mais de 2 casas e texto que não é número', function (string $valor): void {
    expect(fn () => Dinheiro::de($valor))->toThrow(InvalidArgumentException::class);
})->with(['10.123', 'abc', '1,50', '', '1e3']);
