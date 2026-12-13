<?php

declare(strict_types=1);

/*
 * O QUE É: testes das conversões de dinheiro e percentual.
 * PROVA: [Invariante I5] nada passa por float; [Invariante I3] soma em centésimos inteiros.
 */

use App\Support\Dinheiro;
use App\Support\Percentual;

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

it('I3: converte percentuais para centésimos inteiros', function (): void {
    expect(Percentual::emCentesimos('33.34'))->toBe(3334)
        ->and(Percentual::emCentesimos('33.3'))->toBe(3330)
        ->and(Percentual::emCentesimos('100'))->toBe(10000)
        ->and(Percentual::emCentesimos('0.01'))->toBe(1);
});

it('I3: 33.34 + 33.33 + 33.33 soma exatamente 100.00', function (): void {
    $soma = Percentual::emCentesimos('33.34') + Percentual::emCentesimos('33.33') + Percentual::emCentesimos('33.33');

    expect($soma)->toBe(Percentual::CEM)
        ->and(Percentual::deCentesimos($soma))->toBe('100.00');
});

it('recusa percentual com 3 casas ou negativo', function (string $valor): void {
    expect(fn () => Percentual::emCentesimos($valor))->toThrow(InvalidArgumentException::class);
})->with(['33.333', '-10', 'abc', '1000']);
