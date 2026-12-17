<?php

declare(strict_types=1);

/*
 * O QUE É: testes de grupo (classificação opcional do item) e da cor hexadecimal.
 * PROVA: [Spec 16] RN-01 a RN-06.
 */

use App\Actions\Grupos\CriarGrupo;
use App\Data\DadosGrupo;
use App\Enums\PapelUsuario;
use App\Models\Grupo;
use App\Models\Item;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('RN-01: item sem grupo é aceito e grupo_id fica null', function (): void {
    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/itens', ['nome' => 'Carro da casa'])
        ->assertCreated()
        ->assertJsonPath('data.grupo_id', null)
        ->assertJsonPath('data.grupo', null);
});

it('RN-01: o admin liga um item a um grupo e a lista devolve a cor', function (): void {
    $grupo = Grupo::factory()->create(['nome' => 'Educação', 'nome_normalizado' => 'educacao', 'cor' => '#1D4ED8']);

    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/itens', ['nome' => 'Curso de inglês', 'grupo_id' => $grupo->id])
        ->assertCreated()
        ->assertJsonPath('data.grupo_id', $grupo->id)
        ->assertJsonPath('data.grupo.nome', 'Educação')
        ->assertJsonPath('data.grupo.cor', '#1D4ED8');
});

it('RN-02: grupo_id inexistente é recusado (422)', function (): void {
    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/itens', ['nome' => 'Notebook', 'grupo_id' => 999999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['grupo_id']);
});

it('RN-03: " educacao " é o mesmo grupo que "Educação"', function (): void {
    $admin = User::factory()->admin()->create();
    $criar = app(CriarGrupo::class);
    $criar->executar(new DadosGrupo('Educação', '#1d4ed8'), $admin);

    expect(fn () => $criar->executar(new DadosGrupo(' educacao ', '#047857'), $admin))
        ->toThrow(ValidationException::class);

    expect(Grupo::query()->sole()->cor)->toBe('#1D4ED8');
});

it('RN-04: o admin grava a cor em maiúsculas e uma cor inválida recebe 422', function (): void {
    $grupo = Grupo::factory()->create(['nome' => 'Alimentação', 'nome_normalizado' => 'alimentacao', 'cor' => '#1D4ED8']);
    $admin = entrarComo(PapelUsuario::Admin);

    $admin->patchJson("/api/v1/grupos/{$grupo->id}", ['nome' => 'Alimentação', 'cor' => '#c2410c'])
        ->assertOk()
        ->assertJsonPath('data.cor', '#C2410C');

    $admin->patchJson("/api/v1/grupos/{$grupo->id}", ['nome' => 'Alimentação', 'cor' => 'laranja'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cor']);

    expect($grupo->refresh()->cor)->toBe('#C2410C');
});

it('RN-05: consulta lê os grupos e não cria nem exclui (403)', function (): void {
    $grupo = Grupo::factory()->create(['nome' => 'Moradia', 'nome_normalizado' => 'moradia', 'cor' => '#047857']);

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/grupos')
        ->assertOk()
        ->assertJsonPath('data.0.nome', 'Moradia');

    entrarComo(PapelUsuario::Consulta)
        ->postJson('/api/v1/grupos', ['nome' => 'Lazer', 'cor' => '#475569'])
        ->assertForbidden();

    entrarComo(PapelUsuario::Consulta)
        ->deleteJson("/api/v1/grupos/{$grupo->id}")
        ->assertForbidden();
});

it('RN-07: o admin cria, renomeia e exclui um grupo sem itens', function (): void {
    $admin = entrarComo(PapelUsuario::Admin);

    $id = $admin->postJson('/api/v1/grupos', ['nome' => '  Lazer  ', 'cor' => '#475569'])
        ->assertCreated()
        ->assertJsonPath('data.nome', 'Lazer')
        ->json('data.id');

    $admin->patchJson("/api/v1/grupos/{$id}", ['nome' => 'Lazer da casa', 'cor' => '#475569'])
        ->assertOk()
        ->assertJsonPath('data.nome', 'Lazer da casa');

    $admin->deleteJson("/api/v1/grupos/{$id}", ['confirmado' => true])->assertNoContent();

    expect(Grupo::find($id))->toBeNull();
});

it('RN-07: grupo com item é excluído em cascata se confirmado', function (): void {
    $grupo = Grupo::factory()->create();
    $item = Item::factory()->create(['grupo_id' => $grupo->id]);

    entrarComo(PapelUsuario::Admin)
        ->deleteJson("/api/v1/grupos/{$grupo->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirmado']);

    entrarComo(PapelUsuario::Admin)
        ->deleteJson("/api/v1/grupos/{$grupo->id}", ['confirmado' => true])
        ->assertNoContent();

    expect(Grupo::find($grupo->id))->toBeNull();
    expect(Item::find($item->id))->toBeNull();
});

it('RN-06: o seed cria Educação, Moradia, Alimentação e Assinaturas', function (): void {
    $this->seed();

    expect(Grupo::query()->pluck('cor', 'nome')->all())->toEqualCanonicalizing([
        'Alimentação' => '#C2410C',
        'Assinaturas' => '#6D28D9',
        'Educação' => '#1D4ED8',
        'Moradia' => '#047857',
    ]);

    expect(Item::query()->where('nome', 'Curso de inglês')->firstOrFail()->grupo?->nome)->toBe('Educação');
    expect(Item::query()->where('nome', 'Carro')->firstOrFail()->grupo_id)->toBeNull();
});
