<?php

declare(strict_types=1);

/*
 * O QUE É: testes do utilitário de CPF.
 * PROVA: [Spec 02] RN-01 (DV válido), RN-02 (normalização), seção 9 (dígitos repetidos), Q01.2 (máscara).
 * NOTA: os CPFs aqui são gerados ou montados só para teste; nenhum é de pessoa real.
 */

use App\Support\Cpf;

it('normaliza removendo pontuação', function (): void {
    expect(Cpf::normalizar('123.456.789-09'))->toBe('12345678909');
});

it('aceita CPF com DV correto, com e sem pontuação', function (): void {
    $cpf = Cpf::gerarFicticio();

    expect(Cpf::valido($cpf))->toBeTrue()
        ->and(Cpf::valido(Cpf::formatar($cpf)))->toBeTrue();
});

it('recusa DV errado, tamanho errado e dígitos todos iguais', function (string $cpf): void {
    expect(Cpf::valido($cpf))->toBeFalse();
})->with([
    // 123.456.789-09 é a sequência didática com DV correto; trocar o DV para 00 a invalida.
    'DV errado' => '123.456.789-00',
    'curto' => '1234567890',
    'longo' => '123456789012',
    'todos iguais' => '111.111.111-11',
    'vazio' => '',
]);

it('recusa um CPF quando só o último dígito muda', function (): void {
    $cpf = Cpf::gerarFicticio();
    $ultimo = (int) $cpf[10];
    $alterado = substr($cpf, 0, 10).(string) (($ultimo + 1) % 10);

    expect(Cpf::valido($alterado))->toBeFalse();
});

it('Q01.2: mascara escondendo os 3 primeiros e os 2 últimos dígitos', function (): void {
    expect(Cpf::mascarar('12345678909'))->toBe('***.456.789-**')
        ->and(Cpf::mascarar('123.456.789-09'))->toBe('***.456.789-**');
});

it('formata para exibição', function (): void {
    expect(Cpf::formatar('12345678909'))->toBe('123.456.789-09');
});

it('gera CPFs fictícios sempre válidos', function (): void {
    foreach (range(1, 200) as $_) {
        expect(Cpf::valido(Cpf::gerarFicticio()))->toBeTrue();
    }
});
