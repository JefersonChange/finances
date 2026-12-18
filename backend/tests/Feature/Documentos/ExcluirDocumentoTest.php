<?php

declare(strict_types=1);

/**
 * PROVA: Spec 05 RN-17 — excluir comprovante só quando ele está num gasto ou retorno.
 *   O lançamento permanece. Sem vínculo ou em mês fechado, 409. Consulta, 403.
 *   [Invariante I7] mês fechado não perde o arquivo. [Invariante I6] o hash liberado
 *   aceita o mesmo arquivo de novo.
 */

use App\Enums\PapelUsuario;
use App\Models\Auditoria;
use App\Models\Documento;
use App\Models\DocumentoPagina;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/apoio.php';

beforeEach(function (): void {
    Storage::fake('local');
});

it('exclui o comprovante de um gasto e deixa o lançamento', function (): void {
    entrarComo(PapelUsuario::Revisor);
    $lancamento = Lancamento::factory()->create();
    $documento = documentoDe(enviar(arquivoXml(xmlNfeFicticia()), $lancamento)->assertCreated());
    $caminho = $documento->storage_path;

    test()->deleteJson("/api/v1/documentos/{$documento->id}")->assertNoContent();

    expect(Documento::query()->whereKey($documento->id)->exists())->toBeFalse()
        ->and(Lancamento::query()->whereKey($lancamento->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists($caminho))->toBeFalse()
        ->and(Auditoria::query()->where('event', 'documento.excluido')->count())->toBe(1);

    $registro = Auditoria::query()->where('event', 'documento.excluido')->first();
    expect(json_encode($registro?->properties))->not->toContain('texto_extraido');
});

it('exclui o comprovante de um retorno, inclusive as páginas geradas', function (): void {
    entrarComo(PapelUsuario::Admin);
    $retorno = TipoLancamento::factory()->retorno()->create();
    $lancamento = Lancamento::factory()->for($retorno, 'tipo')->create();
    $documento = documentoDe(enviar(danfePdf(), $lancamento)->assertCreated());
    $documento->load('paginasGeradas');
    $caminhos = [
        $documento->storage_path,
        ...$documento->paginasGeradas->pluck('storage_path')->all(),
    ];

    expect($documento->paginasGeradas)->not->toBeEmpty();

    test()->deleteJson("/api/v1/documentos/{$documento->id}")->assertNoContent();

    expect(DocumentoPagina::query()->where('documento_id', $documento->id)->exists())->toBeFalse();
    foreach ($caminhos as $caminho) {
        expect(Storage::disk('local')->exists($caminho))->toBeFalse();
    }
});

it('recusa comprovante que ainda não está num gasto ou retorno', function (): void {
    entrarComo(PapelUsuario::Revisor);
    $documento = documentoDe(enviar(arquivoXml(xmlNfeFicticia()))->assertCreated());

    test()->deleteJson("/api/v1/documentos/{$documento->id}")
        ->assertConflict()
        ->assertJsonPath('message', 'Só é possível excluir um comprovante vinculado a um gasto ou retorno.');

    expect(Documento::query()->whereKey($documento->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists($documento->storage_path))->toBeTrue();
});

it('I7: mês fechado não deixa apagar o comprovante', function (): void {
    entrarComo(PapelUsuario::Revisor);
    $lancamento = Lancamento::factory()->competencia('2026-03-15')->create();
    $documento = documentoDe(enviar(arquivoXml(xmlNfeFicticia()), $lancamento)->assertCreated());
    fecharMes('2026-03-01');

    test()->deleteJson("/api/v1/documentos/{$documento->id}")->assertConflict();

    expect(Documento::query()->whereKey($documento->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists($documento->storage_path))->toBeTrue();
});

it('consulta não exclui comprovante', function (): void {
    $revisor = User::factory()->revisor()->create();
    entrarComo($revisor);
    $lancamento = Lancamento::factory()->create();
    $documento = documentoDe(enviar(arquivoXml(xmlNfeFicticia()), $lancamento)->assertCreated());

    entrarComo(PapelUsuario::Consulta);
    test()->deleteJson("/api/v1/documentos/{$documento->id}")->assertForbidden();
    expect(Documento::query()->whereKey($documento->id)->exists())->toBeTrue();

    entrarComo($revisor);
    test()->deleteJson("/api/v1/documentos/{$documento->id}")->assertNoContent();
});

it('I6: depois de excluir, o mesmo arquivo pode entrar de novo', function (): void {
    entrarComo(PapelUsuario::Revisor);
    $lancamento = Lancamento::factory()->create();
    $documento = documentoDe(enviar(arquivoXml(xmlNfeFicticia()), $lancamento)->assertCreated());

    test()->deleteJson("/api/v1/documentos/{$documento->id}")->assertNoContent();

    enviar(arquivoXml(xmlNfeFicticia(), 'de-novo.xml'), $lancamento)->assertCreated();
    expect(Documento::query()->where('lancamento_id', $lancamento->id)->count())->toBe(1);
});
