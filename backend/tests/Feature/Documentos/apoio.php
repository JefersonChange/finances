<?php

declare(strict_types=1);

/**
 * O QUE É: atalhos dos testes de documentos (Spec 05/06/08).
 * POR QUE EXISTE: todos os testes enviam arquivos fictícios e rodam a cascata; repetir isso em
 *   cada arquivo esconderia o que cada teste prova.
 * CONCEITOS: QUEUE_CONNECTION=sync (phpunit.xml): o `dispatch` roda o Job na hora, então um envio
 *   já termina em AGUARDANDO_REVISAO ou FALHA. Storage::fake isola os arquivos em pasta temporária.
 *   [ADR 11] POST /documentos no cadastro (FK null); POST aninhado se o rascunho já existe.
 */

use App\Models\Documento;
use App\Models\Lancamento;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Support\PdfSintetico;

function xmlNfeFicticia(?callable $alterar = null): string
{
    $xml = (string) file_get_contents(__DIR__.'/../../fixtures/documentos/nfe-exemplo.xml');

    return $alterar === null ? $xml : $alterar($xml);
}

function arquivoXml(string $conteudo, string $nome = 'nota.xml'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nome, $conteudo);
}

function arquivoPdf(string $conteudo, string $nome = 'danfe.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nome, $conteudo);
}

function lancamentoParaAnexo(): Lancamento
{
    if (! isset(test()->lancamentoAnexo) || ! test()->lancamentoAnexo instanceof Lancamento) {
        test()->lancamentoAnexo = Lancamento::factory()->create();
    }

    return test()->lancamentoAnexo;
}

function enviar(UploadedFile $arquivo, ?Lancamento $lancamento = null): TestResponse
{
    if ($lancamento !== null) {
        return test()->post("/api/v1/lancamentos/{$lancamento->id}/documentos", ['arquivo' => $arquivo]);
    }

    return test()->post('/api/v1/documentos', ['arquivo' => $arquivo]);
}

function documentoDe(TestResponse $resposta): Documento
{
    return Documento::query()->findOrFail($resposta->json('data.id'));
}

function danfePdf(string $chave = '35261131287465000107550010000045211123456789', bool $comTotal = true): UploadedFile
{
    return arquivoPdf(PdfSintetico::danfeFicticia($chave, $comTotal));
}
