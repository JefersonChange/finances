<?php

declare(strict_types=1);

/*
 * O QUE É: testes do SensitiveDataMasker (o PiiMasker do sistema).
 * PROVA: [Spec 11] RN-02 (candidatos com e sem pontuação, fronteira), RN-03 (só DV válido),
 *   RN-04 (formato [CPF]/[CNPJ]), RN-05 (CNPJ alfanumérico, inclusive minúsculo), RN-09 (desempenho),
 *   seção 9 (dentro de URL e JSON). Base da Invariante I9.
 * NOTA: todos os documentos são FICTÍCIOS, gerados com DV calculado (tests/Support/DocumentosFicticios).
 */

use App\Privacidade\SensitiveDataMasker;
use App\Support\Cpf;
use App\Support\ValidacoesFiscais;
use Tests\Support\DocumentosFicticios;

beforeEach(function (): void {
    $this->masker = new SensitiveDataMasker;
});

it('mascara CPF válido com e sem pontuação e mantém o de DV inválido (RN-03)', function (): void {
    $cpf = Cpf::gerarFicticio();
    $pedido = DocumentosFicticios::comDvErrado(Cpf::gerarFicticio());
    $texto = 'CPF '.Cpf::formatar($cpf)." e pedido {$pedido}; de novo: {$cpf}.";

    expect($this->masker->mask($texto))->toBe("CPF [CPF] e pedido {$pedido}; de novo: [CPF].");
});

it('mascara CNPJ numérico válido com e sem pontuação e mantém o de DV inválido', function (): void {
    $cnpj = ValidacoesFiscais::gerarCnpjFicticio();
    $errado = DocumentosFicticios::comDvErrado(ValidacoesFiscais::gerarCnpjFicticio());

    expect($this->masker->mask('Emitente '.DocumentosFicticios::cnpjFormatado($cnpj)." ({$cnpj}); código {$errado}"))
        ->toBe("Emitente [CNPJ] ([CNPJ]); código {$errado}");
});

it('mascara CNPJ alfanumérico em maiúsculas e minúsculas e mantém com DV trocado (RN-05)', function (): void {
    $cnpj = DocumentosFicticios::cnpjAlfanumerico();
    $errado = DocumentosFicticios::comDvErrado($cnpj);

    expect($this->masker->mask("A {$cnpj} B ".strtolower($cnpj).' C '.DocumentosFicticios::cnpjFormatado($cnpj)))
        ->toBe('A [CNPJ] B [CNPJ] C [CNPJ]')
        ->and($this->masker->mask("X {$errado}"))->toBe("X {$errado}");
});

it('não pega pedaço de número maior (fronteira, RN-02)', function (): void {
    $cpf = Cpf::gerarFicticio();
    $cnpj = ValidacoesFiscais::gerarCnpjFicticio();
    $chaveDeAcesso = ValidacoesFiscais::gerarChaveFicticia($cnpj); // 44 dígitos, contém o CNPJ dentro

    $texto = "9{$cpf}9 / {$chaveDeAcesso} / A{$cnpj}";

    expect($this->masker->mask($texto))->toBe($texto);
});

it('acha CPF e CNPJ dentro de URL e de JSON (seção 9)', function (): void {
    $cpf = Cpf::gerarFicticio();
    $cnpj = ValidacoesFiscais::gerarCnpjFicticio();
    $json = json_encode(['url' => "https://exemplo.test/?cpf={$cpf}&x=1", 'cnpj' => $cnpj], JSON_UNESCAPED_SLASHES);

    expect($this->masker->mask((string) $json))
        ->toBe('{"url":"https://exemplo.test/?cpf=[CPF]&x=1","cnpj":"[CNPJ]"}');
});

it('não mexe em texto sem documento: valores, datas e códigos', function (): void {
    $texto = 'Total R$ 1.234,56 em 2026-12-13; boleto 23790.12345 60000.123456; pedido 12345678901';

    expect($this->masker->mask($texto))->toBe($texto)
        ->and($this->masker->mask('sem números aqui'))->toBe('sem números aqui');
});

it('é idempotente: mascarar duas vezes dá o mesmo resultado', function (): void {
    $texto = 'CPF '.DocumentosFicticios::cpfFormatado().' CNPJ '.DocumentosFicticios::cnpjFormatado();
    $uma = $this->masker->mask($texto);

    expect($this->masker->mask($uma))->toBe($uma)->toBe('CPF [CPF] CNPJ [CNPJ]');
});

it('mascara 100 KB de texto em menos de 50 ms (RN-09)', function (): void {
    $bloco = 'Lançamento de R$ 123,45 pedido 98765432100 CPF '.DocumentosFicticios::cpfFormatado()
        .' CNPJ '.DocumentosFicticios::cnpjFormatado().' fim. ';
    $texto = str_repeat($bloco, (int) ceil(100 * 1024 / strlen($bloco)));

    $this->masker->mask($texto); // aquece o cache de regex do PCRE
    $inicio = hrtime(true);
    $resultado = $this->masker->mask($texto);
    $ms = (hrtime(true) - $inicio) / 1e6;

    expect(strlen($texto))->toBeGreaterThanOrEqual(100 * 1024)
        ->and($resultado)->not->toMatch('/\d{3}\.\d{3}\.\d{3}-\d{2}/')
        ->and($ms)->toBeLessThan(50.0);
});
