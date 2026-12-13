<?php

declare(strict_types=1);

/**
 * PROVA: [Spec 07 RN-09 a RN-11] confiança = base pela fonte + bônus por validação; falha zera o
 *   bônus e limita a 0,30. Nunca vem da opinião do modelo.
 */

use App\Enums\FonteCampo;
use App\Extracao\CalculadoraConfianca;
use App\Extracao\CampoExtraido;
use App\Extracao\ExtractionResult;

function resultadoCom(FonteCampo $fonte, array $campos, array $itens = []): ExtractionResult
{
    $r = new ExtractionResult;
    foreach ($campos as $nome => $valor) {
        $r->campo($nome, $valor, $fonte);
    }
    foreach ($itens as $valor) {
        $r->itens[] = ['valor_total' => new CampoExtraido($valor, $fonte)];
    }
    (new CalculadoraConfianca)->aplicar($r);

    return $r;
}

it('exemplo da spec: total do modelo (0,40) que bate com Σ itens (+0,40) = 0,80', function (): void {
    $r = resultadoCom(FonteCampo::Modelo, ['valor_total' => '100.00'], ['60.00', '40.00']);
    expect($r->campos['valor_total']->confianca)->toBe(80)
        ->and($r->itens[0]['valor_total']->confianca)->toBe(60);
});

it('falha na soma limita o total a 0,30 e gera aviso', function (): void {
    $r = resultadoCom(FonteCampo::Xml, ['valor_total' => '99.00'], ['60.00', '40.00']);
    expect($r->campos['valor_total']->confianca)->toBe(30)
        ->and(array_column($r->avisos, 'codigo'))->toContain('SOMA_ITENS_DIVERGE');
});

it('PDF: chave válida (+0,50) e CNPJ válido que bate com a chave (+0,40 +0,20)', function (): void {
    $r = resultadoCom(FonteCampo::PdfTexto, [
        'chave_acesso' => '35261131287465000107550010000045211123456789',
        'emitente_cnpj' => '31287465000107',
        'data_emissao' => '2026-11-10',
    ]);
    expect($r->campos['chave_acesso']->confianca)->toBe(100)
        ->and($r->campos['emitente_cnpj']->confianca)->toBe(100)
        ->and($r->campos['data_emissao']->confianca)->toBe(100)
        ->and($r->avisos)->toBe([]);
});

it('CNPJ com DV errado fica em 0,30', function (): void {
    $r = resultadoCom(FonteCampo::PdfTexto, ['emitente_cnpj' => '31287465000108']);
    expect($r->campos['emitente_cnpj']->confianca)->toBe(30)
        ->and($r->campos['emitente_cnpj']->paraArray()['confianca'])->toBe('0.30');
});

it('faixas da tela: alta ≥ 0,90; média 0,60–0,89; baixa < 0,60', function (): void {
    expect(CalculadoraConfianca::faixa(90))->toBe('alta')
        ->and(CalculadoraConfianca::faixa(89))->toBe('media')
        ->and(CalculadoraConfianca::faixa(60))->toBe('media')
        ->and(CalculadoraConfianca::faixa(59))->toBe('baixa');
});
