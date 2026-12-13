<?php

declare(strict_types=1);

/**
 * PROVA: Spec 08: aprovar a revisão cria e aprova os lançamentos numa transação só, com a pessoa
 *   autenticada [I1]; lock otimista [RN-04]; soma ≤ total e itens ignorados com motivo [RN-08];
 *   erro de rateio em um lançamento desfaz tudo [RN-10]; marca de revisão [RN-01 a RN-03].
 */

use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Enums\StatusDocumento;
use App\Enums\StatusLancamento;
use App\Models\Auditoria;
use App\Models\Documento;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/apoio.php';

beforeEach(function (): void {
    Storage::fake('local');
    $this->revisor = User::factory()->create(['papel' => PapelUsuario::Revisor]);
    entrarComo($this->revisor);
    $this->documento = documentoDe(enviar(arquivoXml(xmlNfeFicticia()))->assertCreated());
    $this->tipo = TipoLancamento::factory()->custo()->create();
    $this->ana = Funcionario::factory()->create();
    $this->bia = Funcionario::factory()->create();
});

/** Corpo de um lançamento da revisão. */
function lancamentoRevisao(int $tipoId, string $valor, array $rateios, array $itens = []): array
{
    return [
        'tipo_id' => $tipoId,
        'descricao' => 'Material de escritório',
        'valor' => $valor,
        'data_competencia' => '2026-11-10',
        'rateios' => $rateios,
        'itens_indices' => $itens,
    ];
}

function aprovarRevisao(Documento $documento, array $lancamentos, array $extra = []): TestResponse
{
    return test()->postJson("/api/v1/documentos/{$documento->id}/revisao/aprovar", [
        'version' => $documento->refresh()->version,
        'campos' => ['valor_total' => '95.00', 'emitente_cnpj' => '31287465000107'],
        'lancamentos' => $lancamentos,
        ...$extra,
    ]);
}

it('modo "nota inteira": cria 1 lançamento APROVADO pela pessoa autenticada, ligado ao documento', function (): void {
    $resposta = aprovarRevisao($this->documento, [
        lancamentoRevisao($this->tipo->id, '95.00', [
            ['funcionario_id' => $this->ana->id, 'percentual' => '50.00'],
            ['funcionario_id' => $this->bia->id, 'percentual' => '50.00'],
        ]),
    ])->assertOk();

    $lancamento = Lancamento::query()->findOrFail($resposta->json('lancamentos.0'));
    expect($lancamento->status)->toBe(StatusLancamento::Aprovado)
        ->and($lancamento->aprovado_por)->toBe($this->revisor->id)
        ->and($lancamento->origem)->toBe(OrigemLancamento::Documento)
        ->and($lancamento->documento_id)->toBe($this->documento->id)
        ->and($this->documento->refresh()->status)->toBe(StatusDocumento::Aprovado)
        ->and($this->documento->extracao['final']['campos']['valor_total'])->toEqual([
            'extraido' => '95.00', 'final' => '95.00', 'fonte' => 'XML',
        ]);
});

it('modo "por item": um lançamento por item, todos cobertos', function (): void {
    $rateio = [['funcionario_id' => $this->ana->id, 'percentual' => '100.00']];

    aprovarRevisao($this->documento, [
        lancamentoRevisao($this->tipo->id, '57.00', $rateio, [0]),
        lancamentoRevisao($this->tipo->id, '38.00', $rateio, [1]),
    ])->assertOk();

    expect(Lancamento::query()->where('documento_id', $this->documento->id)->count())->toBe(2);
});

it('RN-08: item fora de todos os lançamentos exige marcar como ignorado (com motivo)', function (): void {
    $rateio = [['funcionario_id' => $this->ana->id, 'percentual' => '100.00']];

    aprovarRevisao($this->documento, [lancamentoRevisao($this->tipo->id, '57.00', $rateio, [0])])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ignorados');

    aprovarRevisao($this->documento, [lancamentoRevisao($this->tipo->id, '57.00', $rateio, [0])], [
        'ignorados' => [['indice' => 1, 'motivo' => 'x']],
    ])->assertUnprocessable()->assertJsonValidationErrors('ignorados.0.motivo');

    aprovarRevisao($this->documento, [lancamentoRevisao($this->tipo->id, '57.00', $rateio, [0])], [
        'ignorados' => [['indice' => 1, 'motivo' => 'Uso pessoal, não entra no investimento']],
    ])->assertOk();
});

it('RN-08: a soma dos lançamentos não passa do total da nota', function (): void {
    aprovarRevisao($this->documento, [
        lancamentoRevisao($this->tipo->id, '95.01', [['funcionario_id' => $this->ana->id, 'percentual' => '100.00']]),
    ])->assertUnprocessable()->assertJsonValidationErrors('lancamentos');

    expect(Lancamento::query()->count())->toBe(0);
});

it('RN-10 / I3: rateio inválido no 2º lançamento desfaz o 1º e o documento continua em revisão', function (): void {
    aprovarRevisao($this->documento, [
        lancamentoRevisao($this->tipo->id, '50.00', [['funcionario_id' => $this->ana->id, 'percentual' => '100.00']]),
        lancamentoRevisao($this->tipo->id, '45.00', [['funcionario_id' => $this->bia->id, 'percentual' => '90.00']]),
    ])->assertUnprocessable()->assertJsonValidationErrors('lancamentos.1.rateios');

    expect(Lancamento::query()->count())->toBe(0)
        ->and($this->documento->refresh()->status)->toBe(StatusDocumento::AguardandoRevisao);
});

it('RN-04: version desatualizada → 409 e nada é gravado', function (): void {
    test()->putJson("/api/v1/documentos/{$this->documento->id}/revisao", [
        'version' => $this->documento->version,
        'dados' => ['observacao' => 'rascunho da outra aba'],
    ])->assertOk();

    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/aprovar", [
        'version' => $this->documento->version, // a version antiga, antes do rascunho
        'campos' => ['valor_total' => '95.00'],
        'lancamentos' => [lancamentoRevisao($this->tipo->id, '95.00', [['funcionario_id' => $this->ana->id, 'percentual' => '100.00']])],
    ])->assertConflict()->assertJsonPath('version_atual', $this->documento->version + 1);

    expect(Lancamento::query()->count())->toBe(0);
});

it('I7: competência em mês fechado → 409 e o documento continua em revisão', function (): void {
    fecharMes('2026-11-01');

    aprovarRevisao($this->documento, [
        lancamentoRevisao($this->tipo->id, '95.00', [['funcionario_id' => $this->ana->id, 'percentual' => '100.00']]),
    ])->assertConflict();

    expect($this->documento->refresh()->status)->toBe(StatusDocumento::AguardandoRevisao);
});

it('rejeitar exige motivo; só admin reabre', function (): void {
    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/rejeitar", ['motivo' => 'x'])
        ->assertUnprocessable();
    test()->postJson("/api/v1/documentos/{$this->documento->id}/revisao/rejeitar", ['motivo' => 'Nota de outra empresa'])
        ->assertOk()->assertJsonPath('data.status', 'REJEITADO');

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
