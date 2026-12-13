<?php

declare(strict_types=1);

/*
 * O QUE É: testes da API de lançamentos (criar, editar, excluir, listar).
 * PROVA: [Spec 04] RN-01, RN-02, RN-06 a RN-10, RN-12, RN-13, RN-15, RN-16; [Invariantes I3, I5];
 *   [Spec 02 RN-06]; [Spec 01 RN-05].
 * VEJA TAMBÉM: TransicoesDeStatusTest.php (aprovar, rejeitar, desaprovar, ajustar).
 */

use App\Enums\FormatoDocumento;
use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Enums\StatusLancamento;
use App\Models\Documento;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function payloadLancamento(array $sobrescrever = []): array
{
    return array_merge([
        'tipo_id' => TipoLancamento::factory()->create()->id,
        'descricao' => 'Curso de negociação',
        'valor' => '1200.00',
        'data_competencia' => now()->startOfMonth()->toDateString(),
        'rateios' => [['funcionario_id' => Funcionario::factory()->create()->id, 'percentual' => '100.00']],
    ], $sobrescrever);
}

it('cria um RASCUNHO com origem FORM e o rateio com a parte em reais (201)', function (): void {
    [$ana, $bruno] = Funcionario::factory()->count(2)->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento([
            'valor' => '100.00',
            'rateios' => [
                ['funcionario_id' => $ana->id, 'percentual' => '33.34'],
                ['funcionario_id' => $bruno->id, 'percentual' => '66.66'],
            ],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'RASCUNHO')
        ->assertJsonPath('data.origem', 'FORM')
        ->assertJsonPath('data.valor', '100.00')
        ->assertJsonPath('data.rateios.0.percentual', '33.34')
        ->assertJsonPath('data.rateios.0.valor_parte', '33.34')
        ->assertJsonPath('data.rateios.1.valor_parte', '66.66');
});

it('RN-02: a origem e o status enviados pelo cliente são ignorados', function (): void {
    $id = entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['origem' => 'AJUSTE', 'status' => 'APROVADO']))
        ->assertCreated()
        ->json('data.id');

    $lancamento = Lancamento::findOrFail($id);
    expect($lancamento->origem)->toBe(OrigemLancamento::Form)
        ->and($lancamento->status)->toBe(StatusLancamento::Rascunho)
        ->and($lancamento->aprovado_por)->toBeNull();
});

it('I5/RN-12: valor como número JSON é recusado (422); como texto "0.30" é gravado exato', function (): void {
    $revisor = entrarComo(PapelUsuario::Revisor);

    $revisor->postJson('/api/v1/lancamentos', payloadLancamento(['valor' => 0.1 + 0.2]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['valor' => 'Envie o valor como texto, por exemplo "123.45" (nunca como número).']);

    $id = $revisor->postJson('/api/v1/lancamentos', payloadLancamento(['valor' => '0.30']))->assertCreated()->json('data.id');

    expect(DB::table('lancamentos')->where('id', $id)->value('valor'))->toBe('0.30');
});

it('RN-01: recusa valor zero, negativo e com 3 casas', function (string $valor): void {
    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['valor' => $valor]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['valor']);
})->with(['0.00', '-10.00', '10.123']);

it('I3/RN-08: rateio 60 + 30 é recusado com a mensagem da soma', function (): void {
    [$ana, $bruno] = Funcionario::factory()->count(2)->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['rateios' => [
            ['funcionario_id' => $ana->id, 'percentual' => '60.00'],
            ['funcionario_id' => $bruno->id, 'percentual' => '30.00'],
        ]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rateios' => 'A soma do rateio deve ser 100%. Hoje está em 90.00%.']);

    expect(Lancamento::count())->toBe(0);
});

it('I3: 33.33 + 33.33 + 33.33 = 99.99 é recusado; 33.34 + 33.33 + 33.33 é aceito', function (): void {
    $f = Funcionario::factory()->count(3)->create();
    $linhas = fn (string $primeiro): array => [
        ['funcionario_id' => $f[0]->id, 'percentual' => $primeiro],
        ['funcionario_id' => $f[1]->id, 'percentual' => '33.33'],
        ['funcionario_id' => $f[2]->id, 'percentual' => '33.33'],
    ];
    $revisor = entrarComo(PapelUsuario::Revisor);

    $revisor->postJson('/api/v1/lancamentos', payloadLancamento(['rateios' => $linhas('33.33')]))->assertUnprocessable();
    $revisor->postJson('/api/v1/lancamentos', payloadLancamento(['rateios' => $linhas('33.34')]))->assertCreated();
});

it('RN-07: funcionário repetido e percentual fora de 0..100 apontam a linha do erro', function (): void {
    $ana = Funcionario::factory()->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['rateios' => [
            ['funcionario_id' => $ana->id, 'percentual' => '50.00'],
            ['funcionario_id' => $ana->id, 'percentual' => '50.00'],
        ]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rateios.1.funcionario_id' => 'Este funcionário já está no rateio.']);

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['rateios' => [
            ['funcionario_id' => $ana->id, 'percentual' => '0.00'],
        ]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rateios.0.percentual']);
});

it('RN-10: rascunho pode ser salvo sem rateio', function (): void {
    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['rateios' => []]))
        ->assertCreated()
        ->assertJsonCount(0, 'data.rateios');
});

it('Spec 02 RN-06: funcionário inativo não entra em rateio novo (422)', function (): void {
    $inativo = Funcionario::factory()->inativo()->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento([
            'rateios' => [['funcionario_id' => $inativo->id, 'percentual' => '100.00']],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rateios.0.funcionario_id' => 'Funcionário inativo não pode entrar em um rateio novo.']);
});

it('Spec 02 RN-06: quem foi desativado DEPOIS continua no rateio ao editar o rascunho', function (): void {
    $funcionario = Funcionario::factory()->create();
    $lancamento = Lancamento::factory()->rateioInteiro($funcionario)->create();
    $funcionario->update(['ativo' => false]);

    entrarComo(PapelUsuario::Revisor)
        ->patchJson("/api/v1/lancamentos/{$lancamento->id}", payloadLancamento([
            'tipo_id' => $lancamento->tipo_id,
            'descricao' => 'Descrição corrigida',
            'rateios' => [['funcionario_id' => $funcionario->id, 'percentual' => '100.00']],
        ]))
        ->assertOk()
        ->assertJsonPath('data.descricao', 'Descrição corrigida');
});

it('RN-13: a mesma idempotency_key 3 vezes com o mesmo conteúdo cria 1 lançamento (201, 200, 200)', function (): void {
    $payload = payloadLancamento(['idempotency_key' => 'teste-chave-1']);
    $revisor = entrarComo(PapelUsuario::Revisor);

    $primeiro = $revisor->postJson('/api/v1/lancamentos', $payload)->assertCreated()->json('data.id');
    $revisor->postJson('/api/v1/lancamentos', $payload)->assertOk()->assertJsonPath('data.id', $primeiro);
    $revisor->postJson('/api/v1/lancamentos', $payload)->assertOk()->assertJsonPath('data.id', $primeiro);

    expect(Lancamento::count())->toBe(1);
});

it('RN-13: a mesma idempotency_key com conteúdo diferente devolve 409', function (): void {
    $payload = payloadLancamento(['idempotency_key' => 'teste-chave-2']);
    $revisor = entrarComo(PapelUsuario::Revisor);

    $revisor->postJson('/api/v1/lancamentos', $payload)->assertCreated();
    $revisor->postJson('/api/v1/lancamentos', array_merge($payload, ['valor' => '999.00']))->assertConflict();

    expect(Lancamento::count())->toBe(1);
});

it('RN-06: só rascunho é editado ou excluído (409 para aprovado)', function (): void {
    $aprovado = Lancamento::factory()->aprovado()->rateioInteiro()->create();
    $revisor = entrarComo(PapelUsuario::Revisor);

    $revisor->patchJson("/api/v1/lancamentos/{$aprovado->id}", payloadLancamento(['tipo_id' => $aprovado->tipo_id]))
        ->assertConflict();
    $revisor->deleteJson("/api/v1/lancamentos/{$aprovado->id}")->assertConflict();

    expect(Lancamento::find($aprovado->id))->not->toBeNull();
});

it('exclui um rascunho e as linhas de rateio dele (204)', function (): void {
    $rascunho = Lancamento::factory()->rateioInteiro()->create();

    entrarComo(PapelUsuario::Revisor)->deleteJson("/api/v1/lancamentos/{$rascunho->id}")->assertNoContent();

    expect(Lancamento::find($rascunho->id))->toBeNull()
        ->and(DB::table('rateios')->where('lancamento_id', $rascunho->id)->count())->toBe(0);
});

it('RN-15: competência em mês fechado é recusada na criação e na edição (409)', function (): void {
    $fechado = now()->subMonths(2)->startOfMonth()->toDateString();
    fecharMes($fechado);
    $rascunho = Lancamento::factory()->create();
    $revisor = entrarComo(PapelUsuario::Revisor);

    $revisor->postJson('/api/v1/lancamentos', payloadLancamento(['data_competencia' => $fechado]))->assertConflict();
    $revisor->patchJson("/api/v1/lancamentos/{$rascunho->id}", payloadLancamento([
        'tipo_id' => $rascunho->tipo_id,
        'data_competencia' => $fechado,
    ]))->assertConflict();
});

it('RN-16: filtra por status, direção, funcionário, período e texto, do mais recente ao mais antigo', function (): void {
    $ana = Funcionario::factory()->create();
    $custo = TipoLancamento::factory()->custo()->create();
    $retorno = TipoLancamento::factory()->retorno()->create();

    $antigo = Lancamento::factory()->for($custo, 'tipo')->competencia('2026-01-01')->rateioInteiro($ana)->create(['descricao' => 'Curso antigo']);
    $novo = Lancamento::factory()->for($custo, 'tipo')->competencia('2026-03-01')->rateioInteiro($ana)->create(['descricao' => 'Curso novo']);
    Lancamento::factory()->for($retorno, 'tipo')->competencia('2026-03-01')->rateioInteiro()->create(['descricao' => 'Venda']);
    Lancamento::factory()->for($custo, 'tipo')->competencia('2026-03-01')->aprovado()->rateioInteiro($ana)->create(['descricao' => 'Salário']);

    $consulta = entrarComo(PapelUsuario::Consulta);

    $consulta->getJson("/api/v1/lancamentos?funcionario_id={$ana->id}&status=RASCUNHO&direcao=CUSTO")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $novo->id)
        ->assertJsonPath('data.1.id', $antigo->id);

    $consulta->getJson('/api/v1/lancamentos?de=2026-02-01&ate=2026-03-31&q=curso')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $novo->id);
});

it('Spec 01 RN-05: consulta não cria lançamento (403), mesmo com corpo vazio', function (): void {
    entrarComo(PapelUsuario::Consulta)->postJson('/api/v1/lancamentos', [])->assertForbidden();
});

it('ADR 11: documento_ids no criar liga o comprovante enviado no cadastro', function (): void {
    $revisor = User::factory()->revisor()->create();
    entrarComo($revisor);
    $documento = Documento::query()->create([
        'uuid' => (string) Str::uuid(),
        'formato' => FormatoDocumento::NfeXml,
        'nome_original' => 'nota.xml',
        'sha256' => hash('sha256', (string) Str::uuid()),
        'storage_path' => 'documentos/x.xml',
        'mime' => 'text/xml',
        'tamanho_bytes' => 10,
        'enviado_por' => $revisor->id,
    ]);

    $id = entrarComo($revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['documento_ids' => [$documento->id]]))
        ->assertCreated()
        ->json('data.id');

    expect($documento->refresh()->lancamento_id)->toBe($id)
        ->and(Lancamento::query()->findOrFail($id)->origem)->toBe(OrigemLancamento::Form);
});
