<?php

declare(strict_types=1);

/*
 * O QUE É: testes da API de tipos de lançamento.
 * PROVA: [Spec 03] RN-01 a RN-05 e os critérios de aceite da seção 10.
 */

use App\Enums\DirecaoLancamento;
use App\Enums\PapelUsuario;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\TipoLancamento;

it('RN-02: "salario" duplica "Salário" na mesma direção (422), mas vale na outra direção (201)', function (): void {
    TipoLancamento::factory()->custo()->chamado('Salário')->create();
    $admin = entrarComo(PapelUsuario::Admin);

    $admin->postJson('/api/v1/tipos-lancamento', ['nome' => ' salario ', 'direcao' => 'CUSTO'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nome' => 'Já existe um tipo com esse nome nesta direção.']);

    $admin->postJson('/api/v1/tipos-lancamento', ['nome' => 'Salário', 'direcao' => 'RETORNO'])
        ->assertCreated()
        ->assertJsonPath('data.direcao', 'RETORNO');
});

it('RN-03: a direção não muda quando o tipo já tem lançamento (409)', function (): void {
    $tipo = TipoLancamento::factory()->custo()->create();
    Lancamento::factory()->for($tipo, 'tipo')->create();

    entrarComo(PapelUsuario::Admin)
        ->patchJson("/api/v1/tipos-lancamento/{$tipo->id}", ['nome' => $tipo->nome, 'direcao' => 'RETORNO'])
        ->assertConflict();

    expect($tipo->fresh()?->direcao)->toBe(DirecaoLancamento::Custo);
});

it('RN-03: sem lançamentos, a direção pode mudar', function (): void {
    $tipo = TipoLancamento::factory()->custo()->create();

    entrarComo(PapelUsuario::Admin)
        ->patchJson("/api/v1/tipos-lancamento/{$tipo->id}", ['nome' => $tipo->nome, 'direcao' => 'RETORNO'])
        ->assertOk()
        ->assertJsonPath('data.direcao', 'RETORNO');
});

it('RN-04: tipo com lançamento não é excluído (409); sem lançamento é (204)', function (): void {
    $emUso = TipoLancamento::factory()->create();
    Lancamento::factory()->for($emUso, 'tipo')->create();
    $livre = TipoLancamento::factory()->create();
    $admin = entrarComo(PapelUsuario::Admin);

    $admin->deleteJson("/api/v1/tipos-lancamento/{$emUso->id}")->assertConflict();
    $admin->deleteJson("/api/v1/tipos-lancamento/{$livre->id}")->assertNoContent();

    expect(TipoLancamento::find($emUso->id))->not->toBeNull()
        ->and(TipoLancamento::find($livre->id))->toBeNull();
});

it('RN-05: tipo inativo não aceita lançamento novo (422)', function (): void {
    $tipo = TipoLancamento::factory()->inativo()->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos', [
            'tipo_id' => $tipo->id,
            'descricao' => 'Teste',
            'valor' => '10.00',
            'data_competencia' => now()->toDateString(),
            'rateios' => [['funcionario_id' => Funcionario::factory()->create()->id, 'percentual' => '100.00']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['tipo_id']);
});

it('lista filtrando por direção', function (): void {
    TipoLancamento::factory()->custo()->count(2)->create();
    TipoLancamento::factory()->retorno()->create();

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/tipos-lancamento?direcao=RETORNO')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('Matriz: revisor e consulta não criam tipos (403)', function (PapelUsuario $papel): void {
    entrarComo($papel)->postJson('/api/v1/tipos-lancamento', ['nome' => 'X', 'direcao' => 'CUSTO'])->assertForbidden();
})->with([PapelUsuario::Revisor, PapelUsuario::Consulta]);
