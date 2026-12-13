<?php

declare(strict_types=1);

/**
 * PROVA: [Spec 06 RN-15 a RN-18] DV da chave de acesso, DV de CNPJ numérico e alfanumérico, soma
 *   dos itens com tolerância de R$ 0,01 e dados lidos de dentro da chave. Todos os números são
 *   fictícios (gerados com DV válido) ou o exemplo oficial da Receita para CNPJ alfanumérico.
 */

use App\Support\ValidacoesFiscais;

it('confere o DV da chave de acesso', function (string $chave, bool $valida): void {
    expect(ValidacoesFiscais::chaveAcessoValida($chave))->toBe($valida);
})->with([
    'válida' => ['35261131287465000107550010000045211123456789', true],
    'DV errado' => ['35261131287465000107550010000045211123456788', false],
    'curta' => ['3526113128746500010755001000004521112345678', false],
    'com letra' => ['3526113128746500010755001000004521112345678A', false],
]);

it('confere o DV de CNPJ numérico e alfanumérico', function (string $cnpj, bool $valido): void {
    expect(ValidacoesFiscais::cnpjValido($cnpj))->toBe($valido);
})->with([
    'numérico válido' => ['31.287.465/0001-07', true],
    'numérico sem pontuação' => ['31287465000107', true],
    'numérico DV errado' => ['31.287.465/0001-08', false],
    'alfanumérico (exemplo oficial da Receita)' => ['12.ABC.345/01DE-35', true],
    'alfanumérico minúsculo' => ['12abc34501de35', true],
    'alfanumérico DV errado' => ['12.ABC.345/01DE-36', false],
    'todos iguais' => ['00.000.000/0000-00', false],
    'letra no DV' => ['12ABC34501DE3A', false],
]);

it('RN-17: Σ itens − desconto + frete = total, com tolerância de 1 centavo', function (): void {
    expect(ValidacoesFiscais::somaItensConfere(['60.00', '40.00'], '95.00', '5.00', '0.00'))->toBeTrue()
        ->and(ValidacoesFiscais::somaItensConfere(['60.00', '40.00'], '96.00', '5.00', '0.00'))->toBeFalse()
        ->and(ValidacoesFiscais::somaItensConfere(['60.00', '40.00'], '95.01', '5.00', null))->toBeTrue();
});

it('RN-14: lê CNPJ, modelo, série, número e ano/mês de dentro da chave', function (): void {
    expect(ValidacoesFiscais::dadosDaChave('35261131287465000107550010000045211123456789'))->toBe([
        'ano_mes' => '2026-11',
        'cnpj' => '31287465000107',
        'modelo' => '55',
        'serie' => '1',
        'numero' => '4521',
    ]);
});

it('gera CNPJ e chave fictícios sempre válidos', function (): void {
    $cnpj = ValidacoesFiscais::gerarCnpjFicticio();
    expect(ValidacoesFiscais::cnpjValido($cnpj))->toBeTrue()
        ->and(ValidacoesFiscais::chaveAcessoValida(ValidacoesFiscais::gerarChaveFicticia($cnpj)))->toBeTrue();
});
