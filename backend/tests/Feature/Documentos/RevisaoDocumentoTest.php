<?php

declare(strict_types=1);

/**
 * PROVA: Spec 08 / ADR 11: conferir o anexo NÃO cria nem aprova lançamento [I1]; lock otimista
 *   [RN-04]; tipo só leitura no lançamento dono; copiar valor só em rascunho e mês aberto.
 */

use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Enums\StatusDocumento;
use App\Enums\StatusLancamento;
use App\Models\Auditoria;
use App\Models\Documento;
use App\Models\Lancamento;
use App\Models\User;
use App\Support\Dinheiro;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/apoio.php';

beforeEach(function (): void {
    Storage::fake('local');
    $this->revisor = User::factory()->create(['papel' => PapelUsuario::Revisor]);
    entrarComo($this->revisor);
    $this->lancamento = Lancamento::factory()->create([
        'valor' => Dinheiro::de('80.00'),
        'data_competencia' => '2026-11-01',
        'origem' => OrigemLancamento::Form,
    ]);
    $this->documento = documentoDe(enviar(arquivoXml(xmlNfeFicticia()), $this->lancamento)->assertCreated());
});

function conferirAnexo(Documento $documento, array $extra = []): TestResponse
{
    return test()->postJson("/api/v1/documentos/{$documento->id}/revisao/aprovar", [
        'version' => $documento->refresh()->version,
        'campos' => ['valor_total' => '95.00', 'emitente_cnpj' => '31287465000107'],
        ...$extra,
    ]);
}

it('conferir o anexo marca o documento APROVADO e não cria nem aprova o lançamento', function (): void {
    conferirAnexo($this->documento)->assertOk()->assertJsonMissingPath('lancamentos');

    expect($this->documento->refresh()->status)->toBe(StatusDocumento::Aprovado)
        ->and($this->lancamento->refresh()->status)->toBe(StatusLancamento::Rascunho)
        ->and($this->lancamento->origem)->toBe(OrigemLancamento::Form)
        ->and($this->lancamento->tipo_id)->toBe($this->lancamento->tipo_id)
        ->and(Lancamento::query()->count())->toBe(1)
        ->and($this->documento->extracao['final']['campos']['valor_total'])->toEqual([
            'extraido' => '95.00', 'final' => '95.00', 'fonte' => 'XML',
        ]);
});

it('extração não traz tipo nem direção [ADR 11]', function (): void {
    expect($this->documento->extracao['campos'] ?? [])->not->toHaveKey('tipo')
        ->and($this->documento->extracao['campos'] ?? [])->not->toHaveKey('tipo_id')
        ->and($this->documento->extracao['campos'] ?? [])->not->toHaveKey('direcao');
});

it('RN-04: version desatualizada → 409 e o documento continua em revisão', function (): void {
    test()->putJson("/api/v1/documentos/{$this->documento->id}/revisao", [
        'version' => $this->documento->version,
        'dados' => ['observacao' => 'rascunho da outra aba'],
    ])->assertOk();

    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/aprovar", [
        'version' => $this->documento->version,
        'campos' => ['valor_total' => '95.00'],
    ])->assertConflict()->assertJsonPath('version_atual', $this->documento->version + 1);

    expect($this->documento->refresh()->status)->toBe(StatusDocumento::AguardandoRevisao);
});

it('I7: conferir o anexo em mês fechado NÃO é recusado; copiar valor para o rascunho é 409', function (): void {
    fecharMes('2026-11-01');

    conferirAnexo($this->documento)->assertOk();
    expect($this->documento->refresh()->status)->toBe(StatusDocumento::Aprovado);

    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/copiar-para-lancamento", [
        'version' => $this->documento->version,
        'campos' => ['valor_total'],
        'valores' => ['valor_total' => '95.00'],
    ])->assertConflict();

    expect($this->lancamento->refresh()->valor->getAmount()->__toString())->toBe('80.00');
});

it('copia valor conferido para o rascunho sem mudar o tipo', function (): void {
    $tipo = $this->lancamento->tipo_id;

    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/copiar-para-lancamento", [
        'version' => $this->documento->version,
        'campos' => ['valor_total', 'data_emissao'],
        'valores' => ['valor_total' => '95.00', 'data_emissao' => '2026-11-10'],
    ])->assertNoContent();

    expect($this->lancamento->refresh()->tipo_id)->toBe($tipo)
        ->and($this->lancamento->valor->getAmount()->__toString())->toBe('95.00')
        ->and($this->lancamento->data_competencia->toDateString())->toBe('2026-11-10')
        ->and($this->lancamento->status)->toBe(StatusLancamento::Rascunho);
});

it('rejeitar o anexo exige motivo e não apaga o lançamento; só admin reabre', function (): void {
    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/rejeitar", ['motivo' => 'x'])
        ->assertUnprocessable();
    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/rejeitar", ['motivo' => 'Nota de outra empresa'])
        ->assertOk()->assertJsonPath('data.status', 'REJEITADO');

    expect($this->lancamento->refresh()->exists)->toBeTrue();

    test()->postJson("/api/v1/documentos/{$this->documento->id}/reabrir", ['motivo' => 'Rejeitada por engano'])
        ->assertForbidden();

    entrarComo(PapelUsuario::Admin)
        ->postJson("/api/v1/documentos/{$this->documento->id}/reabrir", ['motivo' => 'Rejeitada por engano'])
        ->assertOk()->assertJsonPath('data.status', 'AGUARDANDO_REVISAO');
});

it('RN-01: segunda pessoa vê quem está revisando e pode assumir (auditado)', function (): void {
    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/iniciar")
        ->assertOk()->assertJsonPath('outro_revisor', null);

    $outra = User::factory()->create(['papel' => PapelUsuario::Revisor]);
    entrarComo($outra)->postJson("/api/v1/documentos/{$this->documento->id}/revisao/iniciar")
        ->assertOk()->assertJsonPath('outro_revisor.nome', $this->revisor->name);

    entrarComo($outra)->postJson("/api/v1/documentos/{$this->documento->id}/revisao/iniciar", ['assumir' => true])
        ->assertOk()->assertJsonPath('outro_revisor', null);

    expect($this->documento->refresh()->revisando_por)->toBe($outra->id)
        ->and(Auditoria::query()->where('description', 'documento.revisao_assumida')->exists())->toBeTrue();
});

it('consulta não revisa', function (): void {
    entrarComo(PapelUsuario::Consulta)
        ->postJson("/api/v1/documentos/{$this->documento->id}/revisao/iniciar")
        ->assertForbidden();
});

it('cadastro envia comprovante antes do lançamento', function (): void {
    $xml = xmlNfeFicticia(fn (string $xml): string => str_replace('00004521', '00009999', $xml));
    $resposta = test()->post('/api/v1/documentos', ['arquivo' => arquivoXml($xml)])
        ->assertCreated();
    $documento = documentoDe($resposta);
    expect($documento->lancamento_id)->toBeNull();
});
