<?php

declare(strict_types=1);

/*
 * O QUE É: testes da API de lançamentos (criar, editar, excluir, listar).
 * PROVA: [Spec 04] RN-01, RN-02, RN-06, RN-07, RN-08, RN-12, RN-13, RN-15, RN-16, RN-20;
 *   [Invariantes I3, I5]; [Spec 02 RN-05]; [Spec 01 RN-05].
 * VEJA TAMBÉM: TransicoesDeStatusTest.php (aprovar, rejeitar, desaprovar, ajustar).
 */

use App\Enums\FormatoDocumento;
use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Enums\StatusLancamento;
use App\Models\Documento;
use App\Models\Item;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function payloadLancamento(array $sobrescrever = []): array
{
    return array_merge([
        'item_id' => Item::factory()->create()->id,
        'tipo_id' => TipoLancamento::factory()->create()->id,
        'descricao' => 'Curso de negociação',
        'valor' => '1200.00',
        'data_competencia' => now()->startOfMonth()->toDateString(),
    ], $sobrescrever);
}

it('cria um RASCUNHO com origem FORM, ligado ao item (201)', function (): void {
    $item = Item::factory()->create(['nome' => 'Cartão de crédito', 'nome_normalizado' => 'cartao de credito']);

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['item_id' => $item->id, 'valor' => '100.00']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'RASCUNHO')
        ->assertJsonPath('data.origem', 'FORM')
        ->assertJsonPath('data.valor', '100.00')
        ->assertJsonPath('data.item_id', $item->id)
        ->assertJsonPath('data.item.nome', 'Cartão de crédito')
        ->assertJsonMissingPath('data.rateios');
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

it('I3/RN-07: lançamento sem item é recusado (422) e nada é gravado', function (): void {
    $payload = payloadLancamento();
    unset($payload['item_id']);

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['item_id']);

    expect(Lancamento::count())->toBe(0);
});

it('RN-08/Spec 02 RN-05: item inativo não recebe lançamento novo (422)', function (): void {
    $inativo = Item::factory()->inativo()->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', payloadLancamento(['item_id' => $inativo->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['item_id' => 'Este item está inativo e não aceita lançamentos novos.']);
});

it('RN-08: item desativado DEPOIS não trava a edição do rascunho', function (): void {
    $item = Item::factory()->create();
    $lancamento = Lancamento::factory()->doItem($item)->create();
    $item->update(['ativo' => false]);

    entrarComo(PapelUsuario::Revisor)
        ->patchJson("/api/v1/lancamentos/{$lancamento->id}", payloadLancamento([
            'item_id' => $item->id,
            'tipo_id' => $lancamento->tipo_id,
            'descricao' => 'Descrição corrigida',
        ]))
        ->assertOk()
        ->assertJsonPath('data.descricao', 'Descrição corrigida');
});

it('RN-07: o item do rascunho não muda na edição (422)', function (): void {
    $lancamento = Lancamento::factory()->create();
    $outro = Item::factory()->create();

    entrarComo(PapelUsuario::Revisor)
        ->patchJson("/api/v1/lancamentos/{$lancamento->id}", payloadLancamento([
            'item_id' => $outro->id,
            'tipo_id' => $lancamento->tipo_id,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['item_id']);

    expect($lancamento->refresh()->item_id)->not->toBe($outro->id);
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
    $aprovado = Lancamento::factory()->aprovado()->create();
    $revisor = entrarComo(PapelUsuario::Revisor);

    $revisor->patchJson("/api/v1/lancamentos/{$aprovado->id}", payloadLancamento(['item_id' => $aprovado->item_id, 'tipo_id' => $aprovado->tipo_id]))
        ->assertConflict();
    $revisor->deleteJson("/api/v1/lancamentos/{$aprovado->id}")->assertConflict();

    expect(Lancamento::find($aprovado->id))->not->toBeNull();
});

it('exclui um rascunho (204) e o item continua', function (): void {
    $rascunho = Lancamento::factory()->create();

    entrarComo(PapelUsuario::Revisor)->deleteJson("/api/v1/lancamentos/{$rascunho->id}")->assertNoContent();

    expect(Lancamento::find($rascunho->id))->toBeNull()
        ->and(Item::find($rascunho->item_id))->not->toBeNull();
});

it('RN-15: competência em mês fechado é recusada na criação e na edição (409)', function (): void {
    $fechado = now()->subMonths(2)->startOfMonth()->toDateString();
    fecharMes($fechado);
    $rascunho = Lancamento::factory()->create();
    $revisor = entrarComo(PapelUsuario::Revisor);

    $revisor->postJson('/api/v1/lancamentos', payloadLancamento(['data_competencia' => $fechado]))->assertConflict();
    $revisor->patchJson("/api/v1/lancamentos/{$rascunho->id}", payloadLancamento([
        'item_id' => $rascunho->item_id,
        'tipo_id' => $rascunho->tipo_id,
        'data_competencia' => $fechado,
    ]))->assertConflict();
});

it('RN-16: filtra por status, direção, item, período e texto, do mais recente ao mais antigo', function (): void {
    $carro = Item::factory()->create();
    $custo = TipoLancamento::factory()->custo()->create();
    $retorno = TipoLancamento::factory()->retorno()->create();

    $antigo = Lancamento::factory()->for($custo, 'tipo')->competencia('2026-01-01')->doItem($carro)->create(['descricao' => 'Curso antigo']);
    $novo = Lancamento::factory()->for($custo, 'tipo')->competencia('2026-03-01')->doItem($carro)->create(['descricao' => 'Curso novo']);
    Lancamento::factory()->for($retorno, 'tipo')->competencia('2026-03-01')->create(['descricao' => 'Venda']);
    Lancamento::factory()->for($custo, 'tipo')->competencia('2026-03-01')->aprovado()->doItem($carro)->create(['descricao' => 'Salário']);

    $consulta = entrarComo(PapelUsuario::Consulta);

    $consulta->getJson("/api/v1/lancamentos?item_id={$carro->id}&status=RASCUNHO&direcao=CUSTO")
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

it('RN-20: sem comprovante lista custo e retorno, esconde quem tem anexo e ainda aprova', function (): void {
    $custo = TipoLancamento::factory()->custo()->create();
    $retorno = TipoLancamento::factory()->retorno()->create();
    $semCusto = Lancamento::factory()->for($custo, 'tipo')->create(['descricao' => 'Sem nota']);
    $semRetorno = Lancamento::factory()->for($retorno, 'tipo')->create(['descricao' => 'Sem recibo']);
    $comNota = Lancamento::factory()->for($custo, 'tipo')->create(['descricao' => 'Com nota']);
    $revisor = User::factory()->revisor()->create();

    Documento::query()->create([
        'uuid' => (string) Str::uuid(),
        'formato' => FormatoDocumento::NfeXml,
        'nome_original' => 'nota.xml',
        'sha256' => hash('sha256', (string) Str::uuid()),
        'storage_path' => 'documentos/com-nota.xml',
        'mime' => 'text/xml',
        'tamanho_bytes' => 10,
        'enviado_por' => $revisor->id,
        'lancamento_id' => $comNota->id,
    ]);

    $resposta = entrarComo($revisor)->getJson('/api/v1/lancamentos?sem_comprovante=1')->assertOk();
    $ids = collect($resposta->json('data'))->pluck('id');

    expect($ids)->toContain($semCusto->id)
        ->and($ids)->toContain($semRetorno->id)
        ->and($ids)->not->toContain($comNota->id);

    entrarComo($revisor)
        ->postJson("/api/v1/lancamentos/{$semCusto->id}/aprovar")
        ->assertOk()
        ->assertJsonPath('data.status', 'APROVADO');

    entrarComo($revisor)
        ->getJson('/api/v1/lancamentos?sem_comprovante=talvez')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sem_comprovante']);
});
