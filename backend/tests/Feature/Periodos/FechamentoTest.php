<?php

declare(strict_types=1);

/*
 * O QUE É: testes do fechamento de mês e da proteção de mês fechado no banco.
 * PROVA: Spec 10 RN-12 a RN-16, [Invariante I7] (Action + trigger) e o JSON canônico do snapshot.
 * CONCEITOS:
 *   - "Mês passado" = 2 meses atrás (nunca o mês corrente, que não fecha, Q10.3).
 *   - O trigger é testado com SQL DIRETO (DB::table), sem passar por Action nenhuma.
 */

use App\Enums\PapelUsuario;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\PeriodoFechado;
use App\Models\TipoLancamento;
use App\Models\User;
use App\Reports\SnapshotPeriodo;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->mes = CarbonImmutable::now()->subMonths(2)->startOfMonth();
    $this->competencia = $this->mes->format('Y-m');
});

function fecharPelaApi(string $competencia, PapelUsuario $papel = PapelUsuario::Admin): TestResponse
{
    return entrarComo($papel)->postJson('/api/v1/periodos-fechados', ['competencia' => $competencia]);
}

it('RN-12: admin fecha mês passado → 201 com hash de 64 caracteres', function (): void {
    Lancamento::factory()->competencia($this->mes->addDays(9)->toDateString())->valor('300.00')->aprovado()->rateioInteiro()->create();

    $resposta = fecharPelaApi($this->competencia)
        ->assertCreated()
        ->assertJsonPath('data.competencia', $this->competencia);

    expect($resposta->json('data.snapshot_hash'))->toMatch('/^[0-9a-f]{64}$/');
    $this->assertDatabaseHas('auditoria', ['event' => 'periodo.fechado']);
});

it('RN-12: revisor e consulta → 403', function (PapelUsuario $papel): void {
    fecharPelaApi($this->competencia, $papel)->assertForbidden();
    expect(PeriodoFechado::query()->count())->toBe(0);
})->with([PapelUsuario::Revisor, PapelUsuario::Consulta]);

it('RN-12/Q10.3: mês corrente e mês futuro → 422', function (): void {
    fecharPelaApi(now()->format('Y-m'))->assertUnprocessable()->assertJsonValidationErrors('competencia');
    fecharPelaApi(now()->addMonth()->format('Y-m'))->assertUnprocessable();
});

it('RN-12: formato inválido → 422', function (): void {
    fecharPelaApi('03/2026')->assertUnprocessable()->assertJsonValidationErrors('competencia');
});

it('RN-12/Q10.2: mês já fechado → 409', function (): void {
    fecharPelaApi($this->competencia)->assertCreated();
    fecharPelaApi($this->competencia)->assertConflict();
});

it('RN-12: rascunho com competência no mês → 409 com o rascunho listado', function (): void {
    $rascunho = Lancamento::factory()->competencia($this->mes->addDays(4)->toDateString())->create();

    fecharPelaApi($this->competencia)
        ->assertConflict()
        ->assertJsonPath('pendencias.rascunhos.0.id', $rascunho->id)
        ->assertJsonCount(0, 'pendencias.documentos');

    entrarComo(PapelUsuario::Admin)
        ->getJson("/api/v1/periodos-fechados/pendencias?competencia={$this->competencia}")
        ->assertOk()
        ->assertJsonPath('data.rascunhos.0.id', $rascunho->id);
});

it('RN-12: documento aguardando revisão com emissão no mês bloqueia; emissão em outro mês não', function (): void {
    $usuario = User::factory()->create();
    $documento = function (string $emissao, string $sha) use ($usuario): int {
        $lancamento = Lancamento::factory()->create(['criado_por' => $usuario->id]);

        return DB::table('documentos')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'formato' => 'NFE_XML', 'nome_original' => 'nota.xml', 'sha256' => str_repeat($sha, 64),
            'storage_path' => 'documentos/x.xml', 'mime' => 'application/xml', 'tamanho_bytes' => 10,
            'status' => 'AGUARDANDO_REVISAO', 'enviado_por' => $usuario->id,
            'lancamento_id' => $lancamento->id,
            'extracao' => json_encode(['campos' => ['data_emissao' => ['valor' => $emissao, 'fonte' => 'NfeXmlExtractor']]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };
    $doMes = $documento($this->mes->addDays(2)->toDateString(), 'a');
    $documento($this->mes->subMonth()->toDateString(), 'b');

    fecharPelaApi($this->competencia)
        ->assertConflict()
        ->assertJsonCount(1, 'pendencias.documentos')
        ->assertJsonPath('pendencias.documentos.0.id', $doMes);
});

it('seção 9: mês sem nenhum lançamento pode ser fechado (snapshot vazio)', function (): void {
    fecharPelaApi($this->competencia)->assertCreated();

    $periodo = PeriodoFechado::query()->findOrFail($this->mes->toDateString());
    expect($periodo->snapshot['lancamentos'])->toBe([])
        ->and($periodo->snapshot_hash)->toBe(SnapshotPeriodo::hash(['competencia' => $this->competencia, 'resumo' => [], 'ranking' => [], 'totais_por_tipo' => [], 'lancamentos' => []]));
});

it('RN-14: recalcular o snapshot de um mês fechado dá o MESMO hash', function (): void {
    $ana = Funcionario::factory()->create();
    $bia = Funcionario::factory()->create();
    Lancamento::factory()->competencia($this->mes->addDays(1)->toDateString())->valor('1000.00')->aprovado()->comRateio([[$ana, '70.00'], [$bia, '30.00']])->create();
    Lancamento::factory()->competencia($this->mes->addDays(5)->toDateString())->valor('333.33')->aprovado()
        ->comRateio([[$ana, '33.34'], [$bia, '66.66']])->create(['tipo_id' => TipoLancamento::factory()->retorno()->create()->id]);

    $hash = fecharPelaApi($this->competencia)->assertCreated()->json('data.snapshot_hash');

    expect(SnapshotPeriodo::hash(app(SnapshotPeriodo::class)->calcular($this->mes)))->toBe($hash);
    $this->artisan('invariantes:verificar')->assertExitCode(0);
});

it('[Decisão ADR 7] renomear funcionário ou tipo depois do fechamento não muda o hash', function (): void {
    $ana = Funcionario::factory()->create(['nome' => 'Ana Exemplo']);
    $lancamento = Lancamento::factory()->competencia($this->mes->addDays(1)->toDateString())->aprovado()->rateioInteiro($ana)->create();
    $hash = fecharPelaApi($this->competencia)->json('data.snapshot_hash');

    $ana->update(['nome' => 'Ana Renomeada']);
    TipoLancamento::query()->whereKey($lancamento->tipo_id)->update(['nome' => 'Outro nome']);

    expect(SnapshotPeriodo::hash(app(SnapshotPeriodo::class)->calcular($this->mes)))->toBe($hash);
});

it('RN-13: JSON canônico ordena as chaves em todos os níveis, sem espaços, listas na ordem original', function (): void {
    $json = SnapshotPeriodo::canonico(['b' => '1.00', 'a' => [['z' => 1, 'y' => 2], ['x' => 'ç']]]);

    expect($json)->toBe('{"a":[{"y":2,"z":1},{"x":"ç"}],"b":"1.00"}');
});

it('RN-15/I7: trigger recusa UPDATE, DELETE e INSERT por SQL direto em mês fechado', function (): void {
    $lancamento = Lancamento::factory()->competencia($this->mes->addDays(1)->toDateString())->aprovado()->rateioInteiro()->create();
    fecharMes($this->mes->toDateString());

    $tentativas = [
        'update lançamento' => fn () => DB::table('lancamentos')->where('id', $lancamento->id)->update(['descricao' => 'mudou']),
        'delete lançamento' => fn () => DB::table('lancamentos')->where('id', $lancamento->id)->delete(),
        'update rateio' => fn () => DB::table('rateios')->where('lancamento_id', $lancamento->id)->update(['percentual' => '100.00']),
        'insert rateio' => fn () => DB::table('rateios')->insert(['lancamento_id' => $lancamento->id, 'funcionario_id' => Funcionario::factory()->create()->id, 'percentual' => '0.01']),
        'insert lançamento' => fn () => DB::table('lancamentos')->insert([
            'tipo_id' => $lancamento->tipo_id, 'descricao' => 'novo', 'valor' => '1.00',
            'data_competencia' => $this->mes->addDays(3)->toDateString(), 'origem' => 'FORM', 'status' => 'RASCUNHO',
            'created_at' => now(), 'updated_at' => now(),
        ]),
    ];

    foreach ($tentativas as $nome => $tentativa) {
        DB::transaction(function () use ($tentativa, $nome): void {
            try {
                DB::statement('SAVEPOINT tentativa');
                $tentativa();
                $this->fail("O trigger deixou passar: {$nome}");
            } catch (QueryException $e) {
                expect($e->getCode())->toBe('P0007');
                DB::statement('ROLLBACK TO SAVEPOINT tentativa');
            }
        });
    }

    expect(Lancamento::query()->find($lancamento->id)?->descricao)->toBe($lancamento->descricao);
});

it('RN-15/I7: mover um lançamento de mês aberto PARA dentro do mês fechado também é recusado', function (): void {
    fecharMes($this->mes->toDateString());
    $aberto = Lancamento::factory()->competencia(now()->startOfMonth()->toDateString())->create();

    expect(fn () => DB::table('lancamentos')->where('id', $aberto->id)->update(['data_competencia' => $this->mes->addDays(1)->toDateString()]))
        ->toThrow(QueryException::class, 'Mês fechado');
});

it('RN-15/I7: pela API, aprovar rascunho de mês fechado → 409', function (): void {
    $rascunho = Lancamento::factory()->competencia($this->mes->addDays(1)->toDateString())->rateioInteiro()->create();
    fecharMes($this->mes->toDateString());

    entrarComo(PapelUsuario::Revisor)->postJson("/api/v1/lancamentos/{$rascunho->id}/aprovar")->assertConflict();
});

it('RN-15: erro P0007 do trigger que escapar de uma Action vira 409 (não 500)', function (): void {
    Route::middleware('api')->get('/api/teste-p0007', function (): void {
        DB::statement("DO \$\$ BEGIN RAISE EXCEPTION 'Mês fechado' USING ERRCODE = 'P0007'; END \$\$");
    });

    $this->getJson('/api/teste-p0007')->assertConflict()->assertJsonPath('message', fn (string $m) => str_contains($m, 'Ajustar'));
});

it('RN-16: não existe rota para reabrir nem excluir mês fechado', function (): void {
    fecharPelaApi($this->competencia)->assertCreated();

    entrarComo(PapelUsuario::Admin)->deleteJson("/api/v1/periodos-fechados/{$this->competencia}")->assertNotFound();
    entrarComo(PapelUsuario::Admin)->postJson("/api/v1/periodos-fechados/{$this->competencia}/reabrir")->assertNotFound();
    expect(PeriodoFechado::query()->count())->toBe(1);
});

it('lista os meses fechados para todos os papéis', function (): void {
    fecharMes($this->mes->toDateString());

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/periodos-fechados')
        ->assertOk()
        ->assertJsonPath('data.0.competencia', $this->competencia);
});

it('RN-16: o lançamento informa mes_fechado para a tela escolher entre Desaprovar e Ajustar', function (): void {
    $fechado = Lancamento::factory()->competencia($this->mes->addDays(1)->toDateString())->aprovado()->rateioInteiro()->create();
    $aberto = Lancamento::factory()->aprovado()->rateioInteiro()->create();
    fecharMes($this->mes->toDateString());

    entrarComo(PapelUsuario::Consulta)->getJson("/api/v1/lancamentos/{$fechado->id}")->assertJsonPath('data.mes_fechado', true);
    entrarComo(PapelUsuario::Consulta)->getJson("/api/v1/lancamentos/{$aberto->id}")->assertJsonPath('data.mes_fechado', false);
});
