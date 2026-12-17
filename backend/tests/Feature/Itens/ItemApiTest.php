<?php

declare(strict_types=1);

/*
 * O QUE É: testes da API de itens (o que a pessoa controla: cartão, curso, carro...).
 * PROVA: [Spec 02] RN-01 a RN-06 e os critérios de aceite da seção 10; [Invariante I3] via RN-04.
 * NOTA: nomes de itens são nomes de COISAS, nunca de pessoas reais (CLAUDE.md).
 */

use App\Enums\PapelUsuario;
use App\Models\Auditoria;
use App\Models\Item;
use App\Models\Lancamento;
use App\Models\TipoLancamento;

it('RN-01: o admin cadastra um item (201) e ele nasce ativo', function (): void {
    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/itens', ['nome' => '  Cartão de crédito  ', 'descricao' => 'Cartão da casa'])
        ->assertCreated()
        ->assertJsonPath('data.nome', 'Cartão de crédito')
        ->assertJsonPath('data.descricao', 'Cartão da casa')
        ->assertJsonPath('data.ativo', true);

    expect(Item::query()->sole()->nome_normalizado)->toBe('cartao de credito');
});

it('RN-01: valida o nome em português', function (): void {
    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/itens', ['nome' => 'ab'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nome']);
});

it('RN-02: " cartao nubank " é o mesmo item que "Cartão Nubank" (422)', function (): void {
    $admin = entrarComo(PapelUsuario::Admin);
    $admin->postJson('/api/v1/itens', ['nome' => 'Cartão Nubank'])->assertCreated();

    $admin->postJson('/api/v1/itens', ['nome' => ' cartao nubank '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nome' => 'Já existe um item com esse nome.']);

    expect(Item::count())->toBe(1);
});

it('RN-02: renomear para o nome de outro item também é recusado (422)', function (): void {
    Item::factory()->create(['nome' => 'Carro', 'nome_normalizado' => 'carro']);
    $moto = Item::factory()->create(['nome' => 'Moto', 'nome_normalizado' => 'moto']);

    entrarComo(PapelUsuario::Admin)
        ->patchJson("/api/v1/itens/{$moto->id}", ['nome' => 'CARRO'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nome']);
});

it('RN-03: o mesmo item aceita custo e retorno', function (): void {
    $curso = Item::factory()->create();
    Lancamento::factory()->doItem($curso)->for(TipoLancamento::factory()->custo(), 'tipo')->create();
    Lancamento::factory()->doItem($curso)->for(TipoLancamento::factory()->retorno(), 'tipo')->create();

    entrarComo(PapelUsuario::Consulta)
        ->getJson("/api/v1/lancamentos?item_id={$curso->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('RN-04: item com lançamento em mês aberto é excluído em cascata se confirmado', function (): void {
    $lancamento = Lancamento::factory()->create();
    $itemId = $lancamento->item_id;

    entrarComo(PapelUsuario::Admin)
        ->deleteJson("/api/v1/itens/{$itemId}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirmado']);

    expect(Item::find($itemId))->not->toBeNull();

    entrarComo(PapelUsuario::Admin)
        ->deleteJson("/api/v1/itens/{$itemId}", ['confirmado' => true])
        ->assertNoContent();

    expect(Item::find($itemId))->toBeNull();
    expect(Lancamento::find($lancamento->id))->toBeNull();
});

it('RN-04/I7: item com lançamento em mês fechado não é excluído (409)', function (): void {
    $lancamento = Lancamento::factory()->create(['data_competencia' => '2026-01-15']);
    fecharMes('2026-01-01');

    entrarComo(PapelUsuario::Admin)
        ->deleteJson("/api/v1/itens/{$lancamento->item_id}", ['confirmado' => true])
        ->assertConflict();

    expect(Item::find($lancamento->item_id))->not->toBeNull();
    expect(Lancamento::find($lancamento->id))->not->toBeNull();
});

it('RN-04: item sem lançamento é excluído (204) com confirmação', function (): void {
    $item = Item::factory()->create();

    entrarComo(PapelUsuario::Admin)
        ->deleteJson("/api/v1/itens/{$item->id}", ['confirmado' => true])
        ->assertNoContent();

    expect(Item::find($item->id))->toBeNull();
});

it('RN-04: o admin desativa o item com PATCH ativo=false', function (): void {
    $item = Item::factory()->create();

    entrarComo(PapelUsuario::Admin)
        ->patchJson("/api/v1/itens/{$item->id}", ['nome' => $item->nome, 'ativo' => false])
        ->assertOk()
        ->assertJsonPath('data.ativo', false);
});

it('RN-06: busca por nome ignora acento e maiúsculas ("manutencao" acha "Manutenção do carro")', function (): void {
    Item::factory()->create(['nome' => 'Manutenção do carro', 'nome_normalizado' => 'manutencao do carro']);
    Item::factory()->create(['nome' => 'Academia', 'nome_normalizado' => 'academia']);

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/itens?nome=MANUTENCAO')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nome', 'Manutenção do carro');
});

it('RN-06: filtra por ativo e pagina', function (): void {
    Item::factory()->count(3)->create();
    Item::factory()->inativo()->count(2)->create();

    $consulta = entrarComo(PapelUsuario::Consulta);

    $consulta->getJson('/api/v1/itens?ativo=0')->assertOk()->assertJsonCount(2, 'data');
    $consulta->getJson('/api/v1/itens?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 5);
});

it('a auditoria registra criação, edição e exclusão do item', function (): void {
    $admin = entrarComo(PapelUsuario::Admin);
    $id = $admin->postJson('/api/v1/itens', ['nome' => 'Plano de saúde'])->json('data.id');
    $admin->patchJson("/api/v1/itens/{$id}", ['nome' => 'Plano de saúde familiar'])->assertOk();
    $admin->deleteJson("/api/v1/itens/{$id}", ['confirmado' => true])->assertNoContent();

    expect(Auditoria::query()->where('subject_type', 'item')->pluck('event')->all())
        ->toBe(['item.criado', 'item.atualizado', 'item.excluido']);
});

it('Matriz: revisor e consulta não criam, editam nem excluem item (403)', function (PapelUsuario $papel): void {
    $item = Item::factory()->create();
    $usuario = entrarComo($papel);

    $usuario->postJson('/api/v1/itens', [])->assertForbidden();
    $usuario->patchJson("/api/v1/itens/{$item->id}", ['nome' => 'Outro nome'])->assertForbidden();
    $usuario->deleteJson("/api/v1/itens/{$item->id}")->assertForbidden();
    $usuario->getJson("/api/v1/itens/{$item->id}")->assertOk();
})->with([PapelUsuario::Revisor, PapelUsuario::Consulta]);
