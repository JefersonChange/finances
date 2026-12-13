<?php

declare(strict_types=1);

/*
 * O QUE É: testes das recorrências: geração dos rascunhos (comando) e o CRUD pela API.
 * PROVA: Spec 09 RN-01 a RN-10, critérios de aceite da seção 10, e [Invariante I1] (o comando só
 *   cria RASCUNHO, sem `criado_por`).
 * CONCEITOS:
 *   - `--data` simula "hoje": os testes não dependem do dia em que rodam.
 */

use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Enums\StatusLancamento;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\LancamentoRecorrente;
use App\Models\TipoLancamento;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;

function gerar(string $hoje): void
{
    test()->artisan('recorrencias:gerar', ['--data' => $hoje])->assertExitCode(0);
}

/** @return list<string> */
function competenciasGeradas(LancamentoRecorrente $r): array
{
    return Lancamento::query()->where('recorrencia_id', $r->id)->orderBy('data_competencia')
        ->get()->map(fn (Lancamento $l) => $l->data_competencia->toDateString())->all();
}

it('RN-02: dia 31 em fevereiro gera no último dia de fevereiro', function (): void {
    $r = LancamentoRecorrente::factory()->dia(31)->desde('2026-01-01')->create();

    gerar('2026-03-01');

    expect(competenciasGeradas($r))->toBe(['2026-01-31', '2026-02-28']);
});

it('RN-04 e I1: o rascunho gerado é RECORRENTE, RASCUNHO, sem criador, valor e rateio 100% da recorrência', function (): void {
    $r = LancamentoRecorrente::factory()->dia(5)->desde('2026-03-01')->valor('3210.55')->create(['descricao' => 'Bolsa estágio']);

    gerar('2026-03-05');

    $l = Lancamento::query()->where('recorrencia_id', $r->id)->sole();
    expect($l->status)->toBe(StatusLancamento::Rascunho)
        ->and($l->origem)->toBe(OrigemLancamento::Recorrente)
        ->and($l->criado_por)->toBeNull()
        ->and($l->aprovado_por)->toBeNull()
        ->and((string) $l->valor->getAmount())->toBe('3210.55')
        ->and($l->descricao)->toBe('Bolsa estágio')
        ->and($l->data_competencia->toDateString())->toBe('2026-03-05')
        ->and($l->rateios()->sole()->only(['funcionario_id', 'percentual']))->toEqual(['funcionario_id' => $r->funcionario_id, 'percentual' => '100.00']);
});

it('RN-05: rodar 2 vezes no mesmo dia gera 1 rascunho por recorrência', function (): void {
    $r = LancamentoRecorrente::factory()->dia(1)->desde('2026-03-01')->create();

    gerar('2026-03-10');
    gerar('2026-03-10');

    expect(competenciasGeradas($r))->toBe(['2026-03-01']);
});

it('RN-05: rascunho REJEITADO conta e não é recriado', function (): void {
    $r = LancamentoRecorrente::factory()->dia(1)->desde('2026-03-01')->create();
    gerar('2026-03-02');
    $l = Lancamento::query()->where('recorrencia_id', $r->id)->sole();
    entrarComo(PapelUsuario::Revisor)->postJson("/api/v1/lancamentos/{$l->id}/rejeitar", ['motivo' => 'Não houve bolsa neste mês'])->assertOk();

    gerar('2026-03-03');

    expect(Lancamento::query()->where('recorrencia_id', $r->id)->count())->toBe(1);
});

it('RN-05: o índice único do banco recusa duas gerações no mesmo mês', function (): void {
    $r = LancamentoRecorrente::factory()->dia(1)->desde('2026-03-01')->create();
    gerar('2026-03-02');

    expect(fn () => Lancamento::factory()->competencia('2026-03-20')->create(['recorrencia_id' => $r->id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('RN-03: recupera meses perdidos, mas pula mês fechado', function (): void {
    $r = LancamentoRecorrente::factory()->dia(10)->desde('2026-01-01')->create();
    fecharMes('2026-02-01');

    $this->artisan('recorrencias:gerar', ['--data' => '2026-03-15'])
        ->expectsOutputToContain('Gerados: 2')
        ->expectsOutputToContain('meses fechados pulados: 1')
        ->assertExitCode(0);

    expect(competenciasGeradas($r))->toBe(['2026-01-10', '2026-03-10']);
});

it('RN-03: antes do dia de geração o mês ainda não gera', function (): void {
    $r = LancamentoRecorrente::factory()->dia(20)->desde('2026-03-01')->create();

    gerar('2026-03-19');
    expect(competenciasGeradas($r))->toBe([]);

    gerar('2026-03-20');
    expect(competenciasGeradas($r))->toBe(['2026-03-20']);
});

it('RN-10: início depois do dia de geração começa no mês seguinte', function (): void {
    $r = LancamentoRecorrente::factory()->dia(5)->desde('2026-03-20')->create();

    gerar('2026-04-30');

    expect(competenciasGeradas($r))->toBe(['2026-04-05']);
});

it('RN-01: respeita o fim da vigência', function (): void {
    $r = LancamentoRecorrente::factory()->dia(5)->desde('2026-01-01', '2026-02-10')->create();

    gerar('2026-05-30');

    expect(competenciasGeradas($r))->toBe(['2026-01-05', '2026-02-05']);
});

it('RN-07: funcionário desativado ou desligado para de gerar; recorrência inativa também', function (): void {
    $inativo = LancamentoRecorrente::factory()->desde('2026-01-01')->create(['funcionario_id' => Funcionario::factory()->inativo()->create()->id]);
    $desligado = LancamentoRecorrente::factory()->dia(5)->desde('2026-01-01')->create([
        'funcionario_id' => Funcionario::factory()->create(['admitido_em' => '2025-01-01', 'desligado_em' => '2026-02-01'])->id,
    ]);
    $parada = LancamentoRecorrente::factory()->desde('2026-01-01')->inativa()->create();

    gerar('2026-04-30');

    expect(competenciasGeradas($inativo))->toBe([])
        ->and(competenciasGeradas($desligado))->toBe(['2026-01-05'])
        ->and(competenciasGeradas($parada))->toBe([]);
});

it('RN-06: editar o valor muda só as gerações futuras', function (): void {
    $r = LancamentoRecorrente::factory()->dia(1)->desde('2026-03-01')->valor('1000.00')->create();
    gerar('2026-03-02');

    entrarComo(PapelUsuario::Admin)->patchJson("/api/v1/recorrencias/{$r->id}", [
        'funcionario_id' => $r->funcionario_id, 'tipo_id' => $r->tipo_id, 'descricao' => 'Salário',
        'valor' => '1200.00', 'dia_do_mes' => 1, 'inicio' => '2026-03-01',
    ])->assertOk()->assertJsonPath('data.valor', '1200.00');
    gerar('2026-04-02');

    $valores = Lancamento::query()->where('recorrencia_id', $r->id)->orderBy('data_competencia')->get()
        ->map(fn (Lancamento $l) => (string) $l->valor->getAmount())->all();
    expect($valores)->toBe(['1000.00', '1200.00']);
});

it('RN-08: 3 rascunhos, um de mês fechado → lote aprova 2 e devolve 1 falha com motivo', function (): void {
    $r = LancamentoRecorrente::factory()->dia(1)->desde('2026-01-01')->create();
    gerar('2026-03-02');
    $ids = Lancamento::query()->where('recorrencia_id', $r->id)->orderBy('data_competencia')->pluck('id')->all();
    fecharMes('2026-01-01');

    $resposta = entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos/aprovar-lote', ['ids' => $ids])
        ->assertOk();

    expect($resposta->json('data.aprovados'))->toBe([$ids[1], $ids[2]])
        ->and($resposta->json('data.falhas.0.id'))->toBe($ids[0])
        ->and($resposta->json('data.falhas.0.motivo'))->toContain('fechado');
});

it('RN-09: o revisor edita o valor do rascunho recorrente antes de aprovar', function (): void {
    $r = LancamentoRecorrente::factory()->dia(1)->desde('2026-03-01')->valor('1000.00')->create();
    gerar('2026-03-02');
    $l = Lancamento::query()->where('recorrencia_id', $r->id)->sole();

    entrarComo(PapelUsuario::Revisor)->patchJson("/api/v1/lancamentos/{$l->id}", [
        'tipo_id' => $l->tipo_id, 'descricao' => 'Salário + hora extra', 'valor' => '1150.00',
        'data_competencia' => '2026-03-01', 'rateios' => [['funcionario_id' => $r->funcionario_id, 'percentual' => '100.00']],
    ])->assertOk()->assertJsonPath('data.valor', '1150.00')->assertJsonPath('data.origem', 'RECORRENTE');
});

it('agenda o comando todos os dias às 06:00 sem sobreposição', function (): void {
    $evento = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'recorrencias:gerar'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('0 6 * * *')
        ->and($evento->withoutOverlapping)->toBeTrue();
});

it('--data inválida → mensagem e exit 1', function (): void {
    $this->artisan('recorrencias:gerar', ['--data' => '2026-02-30'])->assertExitCode(1);
});

// ---- CRUD (Spec 09 seção 7) -------------------------------------------------

function dadosRecorrencia(array $extra = []): array
{
    return [
        'funcionario_id' => Funcionario::factory()->create()->id,
        'tipo_id' => TipoLancamento::factory()->custo()->create()->id,
        'descricao' => '',
        'valor' => '800.00',
        'dia_do_mes' => 10,
        'inicio' => '2026-01-01',
        ...$extra,
    ];
}

it('RN-01: admin cria; descrição vazia vira o nome do tipo', function (): void {
    $dados = dadosRecorrencia();

    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/recorrencias', $dados)
        ->assertCreated()
        ->assertJsonPath('data.descricao', TipoLancamento::query()->findOrFail($dados['tipo_id'])->nome)
        ->assertJsonPath('data.valor', '800.00')
        ->assertJsonMissingPath('data.funcionario.cpf');
});

it('RN-01: valida valor (string > 0), dia 1–31, fim ≥ início, funcionário e tipo ativos', function (): void {
    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/recorrencias', dadosRecorrencia(['valor' => 800, 'dia_do_mes' => 32, 'fim' => '2025-12-01']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['valor', 'dia_do_mes', 'fim']);

    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/recorrencias', dadosRecorrencia([
            'funcionario_id' => Funcionario::factory()->inativo()->create()->id,
            'tipo_id' => TipoLancamento::factory()->inativo()->create()->id,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['funcionario_id', 'tipo_id']);
});

it('Q01.1: revisor lista mas não cria; consulta nem lista', function (): void {
    entrarComo(PapelUsuario::Revisor)->getJson('/api/v1/recorrencias')->assertOk();
    entrarComo(PapelUsuario::Revisor)->postJson('/api/v1/recorrencias', dadosRecorrencia())->assertForbidden();
    entrarComo(PapelUsuario::Consulta)->getJson('/api/v1/recorrencias')->assertForbidden();
});

it('DELETE: sem lançamentos → 204; com lançamentos gerados → 409 (desative)', function (): void {
    $sem = LancamentoRecorrente::factory()->create();
    $com = LancamentoRecorrente::factory()->dia(1)->desde('2026-03-01')->create();
    gerar('2026-03-02');

    entrarComo(PapelUsuario::Admin)->deleteJson("/api/v1/recorrencias/{$sem->id}")->assertNoContent();
    entrarComo(PapelUsuario::Admin)->deleteJson("/api/v1/recorrencias/{$com->id}")->assertConflict();
    entrarComo(PapelUsuario::Revisor)->deleteJson("/api/v1/recorrencias/{$com->id}")->assertForbidden();
});

it('desativar recorrência de funcionário já inativo é permitido', function (): void {
    $funcionario = Funcionario::factory()->create();
    $r = LancamentoRecorrente::factory()->create(['funcionario_id' => $funcionario->id]);
    $funcionario->update(['ativo' => false]);

    entrarComo(PapelUsuario::Admin)->patchJson("/api/v1/recorrencias/{$r->id}", [
        'funcionario_id' => $r->funcionario_id, 'tipo_id' => $r->tipo_id, 'descricao' => $r->descricao,
        'valor' => '3000.00', 'dia_do_mes' => 5, 'inicio' => $r->inicio->toDateString(), 'ativo' => false,
    ])->assertOk()->assertJsonPath('data.ativo', false);
});
