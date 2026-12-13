<?php

declare(strict_types=1);

/**
 * PROVA: [Spec 06 RN-09 a RN-12] o extrator de XML lê a NF-e fictícia, avisa homologação e recusa
 *   DOCTYPE (XXE).
 */

use App\Enums\FormatoDocumento;
use App\Extracao\ErroExtracao;
use App\Extracao\Extratores\NfeXmlExtractor;
use App\Models\Documento;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Documentos/apoio.php';

function documentoXml(string $conteudo): Documento
{
    Storage::fake('local');
    Storage::disk('local')->put('t/nota.xml', $conteudo);

    return new Documento(['formato' => FormatoDocumento::NfeXml, 'storage_path' => 't/nota.xml']);
}

it('lê cabeçalho, itens e chave da NF-e', function (): void {
    $r = (new NfeXmlExtractor)->extract(documentoXml(xmlNfeFicticia()));

    expect($r->valor('valor_total'))->toBe('95.00')
        ->and($r->valor('valor_desconto'))->toBe('5.00')
        ->and($r->valor('numero'))->toBe('4521')
        ->and($r->valor('data_emissao'))->toBe('2026-11-10')
        ->and($r->itens)->toHaveCount(2)
        ->and($r->itens[0]['quantidade']->valor)->toBe('4')
        ->and($r->itens[1]['valor_total']->valor)->toBe('40.00');
});

it('tpAmb=2 (homologação) gera aviso NFE_HOMOLOGACAO', function (): void {
    $r = (new NfeXmlExtractor)->extract(documentoXml(xmlNfeFicticia(fn ($x) => str_replace('<tpAmb>1</tpAmb>', '<tpAmb>2</tpAmb>', $x))));

    expect(array_column($r->avisos, 'codigo'))->toContain('NFE_HOMOLOGACAO');
});

it('recusa DOCTYPE (proteção contra XXE)', function (): void {
    (new NfeXmlExtractor)->extract(documentoXml(xmlNfeFicticia(fn ($x) => str_replace('<nfeProc', '<!DOCTYPE x [<!ENTITY a "b">]><nfeProc', $x))));
})->throws(ErroExtracao::class);
