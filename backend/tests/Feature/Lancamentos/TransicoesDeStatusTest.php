<?php

declare(strict_types=1);

/*
 * O QUE É: testes das transições de status de um lançamento.
 * PROVA: [Spec 04] RN-03, RN-04, RN-05, RN-09, RN-14, RN-15, RN-17, aprovação em lote e
 *   aprovação concorrente; [Invariantes I1, I3, I4, I7]; [Spec 01] RN-09 e RN-13 (auditoria).
 */

use App\Actions\Lancamentos\AprovarLancamento;
use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Enums\StatusLancamento;
use App\Exceptions\ConflitoException;
use App\Models\Auditoria;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

it('RN-04/I1: o revisor aprova; status, aprovado_por e aprovado_em ficam gravados', function (): void {
    $revisor = User::factory()->revisor()->create();
    $rascunho = Lancamento::factory()->rateioInteiro()->create();

    entrarComo($revisor)
        ->postJson("/api/v1/lancamentos/{$rascunho->id}/aprovar")
        ->assertOk()
        ->assertJsonPath('data.status', 'APROVADO')
        ->assertJsonPath('data.aprovado_por', $revisor->id);

    $rascunho->refresh();
    expect($rascunho->status)->toBe(StatusLancamento::Aprovado)
        ->and($rascunho->aprovado_por)->toBe($revisor->id)
        ->and($rascunho->aprovado_em)->not->toBeNull();
});

it('Spec 01 RN-09/RN-13: aprovar gera auditoria com causer, criador e aprovador', function (): void {
    $revisor = User::factory()->revisor()->create();
    $rascunho = Lancamento::factory()->rateioInteiro()->create(['criado_por' => $revisor->id]);

    entrarComo($revisor)->postJson("/api/v1/lancamentos/{$rascunho->id}/aprovar")->assertOk();

    $registro = Auditoria::query()->where('event', 'lancamento.aprovado')->sole();
    expect($registro->causer_id)->toBe($revisor->id)
        ->and($registro->subject_type)->toBe('lancamento')
        ->and($registro->subject_id)->toBe($rascunho->id)
        ->and($registro->getProperty('mesma_pessoa'))->toBeTrue();
});

it('I4/RN-09: aprovar sem rateio é recusado (422)', function (): void {
    $rascunho = Lancamento::factory()->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson("/api/v1/lancamentos/{$rascunho->id}/aprovar")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rateios' => 'Defina o rateio entre funcionários antes de aprovar.']);

    expect($rascunho->fresh()?->status)->toBe(StatusLancamento::Rascunho);
});

it('I3: aprovar com rateio que não soma 100 (inserido à força) é recusado (422)', function (): void {
    $rascunho = Lancamento::factory()->comRateio([[Funcionario::factory()->create(), '90.00']])->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson("/api/v1/lancamentos/{$rascunho->id}/aprovar")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rateios' => 'A soma do rateio deve ser 100%.']);
});

it('RN-03: aprovar o que já está aprovado devolve 409', function (): void {
    $aprovado = Lancamento::factory()->aprovado()->rateioInteiro()->create();

    entrarComo(PapelUsuario::Revisor)->postJson("/api/v1/lancamentos/{$aprovado->id}/aprovar")->assertConflict();
});

it('concorrência: o segundo a aprovar o mesmo rascunho recebe 409 e o aprovador não muda', function (): void {
    $primeiro = User::factory()->revisor()->create();
    $segundo = User::factory()->revisor()->create();
    $rascunho = Lancamento::factory()->rateioInteiro()->create();
    $aprovar = app(AprovarLancamento::class);

    // O segundo trabalha com a cópia ANTIGA (ainda rascunho) que tinha na memória:
    // a Action relê a linha com FOR UPDATE e enxerga o status real.
    $copiaAntiga = Lancamento::findOrFail($rascunho->id);
    $aprovar->executar($rascunho, $primeiro);

    expect(fn () => $aprovar->executar($copiaAntiga, $segundo))->toThrow(ConflitoException::class);
    expect($rascunho->fresh()?->aprovado_por)->toBe($primeiro->id);
});

it('I1: a Action recusa aprovador sem papel de admin/revisor, mesmo chamada fora do HTTP', function (): void {
    $consulta = User::factory()->consulta()->create();
    $rascunho = Lancamento::factory()->rateioInteiro()->create();

    expect(fn () => app(AprovarLancamento::class)->executar($rascunho, $consulta))
        ->toThrow(AuthorizationException::class);
});

it('RN-15/I7: aprovar lançamento de mês fechado devolve 409', function (): void {
    $mes = now()->subMonths(2)->startOfMonth()->toDateString();
    $rascunho = Lancamento::factory()->competencia($mes)->rateioInteiro()->create();
    fecharMes($mes);

    entrarComo(PapelUsuario::Revisor)->postJson("/api/v1/lancamentos/{$rascunho->id}/aprovar")->assertConflict();
});

it('RN-05: rejeitar exige motivo e grava quem, quando e por quê', function (): void {
    $revisor = User::factory()->revisor()->create();
    $rascunho = Lancamento::factory()->create();

    entrarComo($revisor)->postJson("/api/v1/lancamentos/{$rascunho->id}/rejeitar", ['motivo' => 'x'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['motivo']);

    entrarComo($revisor)->postJson("/api/v1/lancamentos/{$rascunho->id}/rejeitar", ['motivo' => 'Nota duplicada'])
        ->assertOk()
        ->assertJsonPath('data.status', 'REJEITADO')
        ->assertJsonPath('data.motivo_rejeicao', 'Nota duplicada')
        ->assertJsonPath('data.rejeitado_por', $revisor->id);
});

it('RN-03: REJEITADO é final: não aprova nem rejeita de novo (409)', function (): void {
    $rejeitado = Lancamento::factory()->rateioInteiro()->create([
        'status' => StatusLancamento::Rejeitado,
        'motivo_rejeicao' => 'Teste',
    ]);
    $revisor = entrarComo(PapelUsuario::Revisor);

    $revisor->postJson("/api/v1/lancamentos/{$rejeitado->id}/aprovar")->assertConflict();
    $revisor->postJson("/api/v1/lancamentos/{$rejeitado->id}/rejeitar", ['motivo' => 'De novo'])->assertConflict();
});

it('RN-17: admin desaprova em mês aberto; volta a RASCUNHO sem aprovado_por', function (): void {
    $admin = User::factory()->admin()->create();
    $aprovado = Lancamento::factory()->aprovado()->rateioInteiro()->create();

    entrarComo($admin)
        ->postJson("/api/v1/lancamentos/{$aprovado->id}/desaprovar", ['motivo' => 'Valor digitado errado'])
        ->assertOk()
        ->assertJsonPath('data.status', 'RASCUNHO')
        ->assertJsonPath('data.aprovado_por', null)
        ->assertJsonPath('data.desaprovado_por', $admin->id)
        ->assertJsonPath('data.motivo_desaprovacao', 'Valor digitado errado');

    expect(Auditoria::query()->where('event', 'lancamento.desaprovado')->count())->toBe(1);
});

it('RN-17: revisor não desaprova (403)', function (): void {
    $aprovado = Lancamento::factory()->aprovado()->rateioInteiro()->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson("/api/v1/lancamentos/{$aprovado->id}/desaprovar", ['motivo' => 'Tentativa'])
        ->assertForbidden();
});

it('RN-17/I7: desaprovar em mês fechado devolve 409', function (): void {
    $mes = now()->subMonths(2)->startOfMonth()->toDateString();
    $aprovado = Lancamento::factory()->competencia($mes)->aprovado()->rateioInteiro()->create();
    fecharMes($mes);

    entrarComo(PapelUsuario::Admin)
        ->postJson("/api/v1/lancamentos/{$aprovado->id}/desaprovar", ['motivo' => 'Tentativa'])
        ->assertConflict()
        ->assertJsonPath('message', 'Mês fechado: não dá para desaprovar. Use Ajustar.');
});

it('RN-14: ajustar R$ 500 de mês fechado para R$ 450 cria RASCUNHO de -50.00 no mês corrente; original intacto', function (): void {
    $mes = now()->subMonths(2)->startOfMonth()->toDateString();
    $ana = Funcionario::factory()->create();
    $original = Lancamento::factory()->competencia($mes)->valor('500.00')->aprovado()->rateioInteiro($ana)->create();
    fecharMes($mes);

    $resposta = entrarComo(PapelUsuario::Revisor)
        ->postJson("/api/v1/lancamentos/{$original->id}/ajustar", [
            'valor_final' => '450.00',
            'descricao' => 'Ajuste: desconto concedido depois',
        ])
        ->assertCreated()
        ->assertJsonPath('data.origem', 'AJUSTE')
        ->assertJsonPath('data.status', 'RASCUNHO')
        ->assertJsonPath('data.valor', '-50.00')
        ->assertJsonPath('data.data_competencia', now()->startOfMonth()->toDateString())
        ->assertJsonPath('data.ajusta_lancamento_id', $original->id)
        ->assertJsonPath('data.tipo.id', $original->tipo_id)
        ->assertJsonPath('data.rateios.0.funcionario_id', $ana->id)
        ->assertJsonPath('data.rateios.0.valor_parte', '-50.00');

    $original->refresh();
    expect($original->status)->toBe(StatusLancamento::Aprovado)
        ->and((string) $original->valor->getAmount())->toBe('500.00');

    // O ajuste também passa pela aprovação humana, normalmente.
    entrarComo(PapelUsuario::Revisor)->postJson('/api/v1/lancamentos/'.$resposta->json('data.id').'/aprovar')->assertOk();
});

it('RN-14: ajuste de lançamento de mês ABERTO devolve 409 (use Desaprovar)', function (): void {
    $aprovado = Lancamento::factory()->aprovado()->rateioInteiro()->create();

    entrarComo(PapelUsuario::Revisor)
        ->postJson("/api/v1/lancamentos/{$aprovado->id}/ajustar", ['valor_final' => '50.00', 'descricao' => 'Ajuste'])
        ->assertConflict();
});

it('RN-14: ajuste com valor final igual ao original devolve 409', function (): void {
    $mes = now()->subMonths(2)->startOfMonth()->toDateString();
    $original = Lancamento::factory()->competencia($mes)->valor('500.00')->aprovado()->rateioInteiro()->create();
    fecharMes($mes);

    entrarComo(PapelUsuario::Revisor)
        ->postJson("/api/v1/lancamentos/{$original->id}/ajustar", ['valor_final' => '500.00', 'descricao' => 'Nada'])
        ->assertConflict();
});

it('aprovação em lote: aprova os válidos e informa o motivo de cada falha', function (): void {
    $ok = Lancamento::factory()->rateioInteiro()->create();
    $semRateio = Lancamento::factory()->create();
    $jaAprovado = Lancamento::factory()->aprovado()->rateioInteiro()->create();

    $resposta = entrarComo(PapelUsuario::Revisor)
        ->postJson('/api/v1/lancamentos/aprovar-lote', ['ids' => [$ok->id, $semRateio->id, $jaAprovado->id, 999999]])
        ->assertOk()
        ->assertJsonPath('data.aprovados', [$ok->id]);

    $falhas = collect($resposta->json('data.falhas'))->keyBy('id');
    expect($falhas)->toHaveCount(3)
        ->and($falhas[$semRateio->id]['motivo'])->toContain('rateio')
        ->and($falhas[999999]['motivo'])->toBe('Lançamento não encontrado.');
});

it('I1: nenhum lançamento criado pela API nasce aprovado, qualquer que seja a origem', function (): void {
    entrarComo(PapelUsuario::Admin)->postJson('/api/v1/lancamentos', [
        'tipo_id' => Lancamento::factory()->create()->tipo_id,
        'descricao' => 'Tentativa',
        'valor' => '10.00',
        'data_competencia' => now()->toDateString(),
        'rateios' => [],
    ])->assertCreated();

    expect(Lancamento::query()->where('status', StatusLancamento::Aprovado)->count())->toBe(0)
        ->and(Lancamento::query()->where('origem', OrigemLancamento::Form)->count())->toBe(2);
});
