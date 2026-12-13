<?php

declare(strict_types=1);

/**
 * PROVA: [Spec 06 RN-05 a RN-07] a cascata roda na ordem, pula quem não suporta, PARA no primeiro
 *   sucesso (sem combinar campos) e, sem sucesso, usa o parcial da última com EXTRACAO_INCOMPLETA.
 * CONCEITOS: extratores falsos (classes anônimas) isolam a regra da cascata dos arquivos reais.
 */

use App\Enums\FonteCampo;
use App\Enums\FormatoDocumento;
use App\Extracao\CalculadoraConfianca;
use App\Extracao\DocumentExtractor;
use App\Extracao\ExtractionResult;
use App\Extracao\OrquestradorExtracao;
use App\Models\Documento;

function extratorFalso(string $nome, bool $suporta, ?string $total, array $chamadas = []): DocumentExtractor
{
    return new class($nome, $suporta, $total) implements DocumentExtractor
    {
        public int $chamadas = 0;

        public function __construct(private string $n, private bool $s, private ?string $t) {}

        public function nome(): string
        {
            return $this->n;
        }

        public function supports(Documento $documento): bool
        {
            return $this->s;
        }

        public function extract(Documento $documento): ExtractionResult
        {
            $this->chamadas++;
            $r = new ExtractionResult;
            $r->campo('valor_total', $this->t, FonteCampo::PdfTexto);
            $r->campo('emitente_nome', "de {$this->n}", FonteCampo::PdfTexto);

            return $r;
        }
    };
}

function documentoFalso(FormatoDocumento $formato = FormatoDocumento::Pdf): Documento
{
    return new Documento(['formato' => $formato]);
}

it('para no primeiro sucesso e não chama os seguintes', function (): void {
    $a = extratorFalso('A', false, '1.00');
    $b = extratorFalso('B', true, '2.00');
    $c = extratorFalso('C', true, '3.00');

    $saida = (new OrquestradorExtracao([$a, $b, $c], new CalculadoraConfianca))->executar(documentoFalso());

    expect($saida['resultado']->valor('valor_total'))->toBe('2.00')
        ->and($saida['estrategias'])->toHaveCount(1)
        ->and($saida['estrategias'][0]['nome'])->toBe('B')
        ->and($c->chamadas)->toBe(0)
        ->and($a->chamadas)->toBe(0);
});

it('não combina campos: o resultado da vencedora é usado inteiro', function (): void {
    $saida = (new OrquestradorExtracao([extratorFalso('A', true, null), extratorFalso('B', true, '2.00')], new CalculadoraConfianca))
        ->executar(documentoFalso());

    expect($saida['resultado']->valor('emitente_nome'))->toBe('de B')
        ->and(array_column($saida['estrategias'], 'sucesso'))->toBe([false, true]);
});

it('sem sucesso: parcial da ÚLTIMA que rodou + aviso EXTRACAO_INCOMPLETA', function (): void {
    $saida = (new OrquestradorExtracao([extratorFalso('A', true, null), extratorFalso('B', true, null)], new CalculadoraConfianca))
        ->executar(documentoFalso());

    expect($saida['resultado']->valor('emitente_nome'))->toBe('de B')
        ->and(array_column($saida['resultado']->avisos, 'codigo'))->toContain('EXTRACAO_INCOMPLETA');
});
