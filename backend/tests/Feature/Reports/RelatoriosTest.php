<?php

declare(strict_types=1);

/*
 * O QUE É: testes das consultas de app/Reports pela API (JSON e CSV) e do Dashboard.
 * PROVA: Spec 10 RN-01 a RN-11 e RN-17, [Invariante I10], e Spec 08 RN-14 (taxa de correção).
 * CONCEITOS:
 *   - Dataset fixo em cada teste; o esperado é escrito à mão em reais com centavos (strings).
 *   - O mês usado é sempre um mês passado e fixo (2026-03), para não depender do dia de hoje.
 */

use App\Enums\PapelUsuario;
use App\Enums\StatusLancamento;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function aprovadoEm(string $data, string $valor, TipoLancamento $tipo, array $rateio, array $extra = []): Lancamento
{
    return Lancamento::factory()
        ->competencia($data)
        ->valor($valor)
        ->aprovado()
        ->comRateio($rateio)
        ->create(['tipo_id' => $tipo->id, ...$extra]);
}

beforeEach(function (): void {
    $this->custo = TipoLancamento::factory()->custo()->chamado('Salário')->create();
    $this->retorno = TipoLancamento::factory()->retorno()->chamado('Vendas')->create();
    $this->ana = Funcionario::factory()->create(['nome' => 'Ana Exemplo']);
    $this->bia = Funcionario::factory()->create(['nome' => 'Bia Exemplo']);
});

it('RN-03: R$ 1.000 rateado 70/30 → A tem investimento 700.00 e B 300.00', function (): void {
    aprovadoEm('2026-03-10', '1000.00', $this->custo, [[$this->ana, '70.00'], [$this->bia, '30.00']]);

    $linhas = entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/relatorios/resumo?de=2026-03&ate=2026-03')
        ->assertOk()
        ->assertJsonPath('meta.base_descricao', 'Por competência')
        ->json('data');

    expect($linhas)->toHaveCount(2)
        ->and($linhas[0])->toMatchArray(['funcionario_id' => $this->ana->id, 'mes' => '2026-03', 'investimento' => '700.00', 'retorno' => '0.00', 'saldo' => '-700.00', 'roi' => '-1.0000'])
        ->and($linhas[1])->toMatchArray(['funcionario_id' => $this->bia->id, 'investimento' => '300.00']);
});

it('RN-05/I10: retorno 500 e investimento 0 → ROI null; investimento 1000 e retorno 1250 → ROI 0.2500', function (): void {
    aprovadoEm('2026-03-05', '500.00', $this->retorno, [[$this->ana, '100.00']]);
    aprovadoEm('2026-03-05', '1000.00', $this->custo, [[$this->bia, '100.00']]);
    aprovadoEm('2026-03-20', '1250.00', $this->retorno, [[$this->bia, '100.00']]);

    $linhas = collect(entrarComo(PapelUsuario::Consulta)->getJson('/api/v1/relatorios/resumo?de=2026-03&ate=2026-03')->json('data'))
        ->keyBy('funcionario_id');

    expect($linhas[$this->ana->id]['roi'])->toBeNull()
        ->and($linhas[$this->ana->id]['saldo'])->toBe('500.00')
        ->and($linhas[$this->bia->id]['roi'])->toBe('0.2500')
        ->and($linhas[$this->bia->id]['saldo'])->toBe('250.00');
});

it('RN-01: rascunho e rejeitado não entram no relatório', function (): void {
    Lancamento::factory()->competencia('2026-03-10')->valor('999.00')->comRateio([[$this->ana, '100.00']])->create(['tipo_id' => $this->custo->id]);
    Lancamento::factory()->competencia('2026-03-10')->valor('888.00')->comRateio([[$this->ana, '100.00']])
        ->create(['tipo_id' => $this->custo->id, 'status' => StatusLancamento::Rejeitado, 'rejeitado_por' => User::factory()->create()->id, 'rejeitado_em' => now(), 'motivo_rejeicao' => 'teste']);

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/relatorios/resumo?de=2026-03&ate=2026-03')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('RN-02: base pagamento usa data_pagamento e informa quantos ficaram de fora', function (): void {
    aprovadoEm('2026-02-25', '100.00', $this->custo, [[$this->ana, '100.00']], ['data_pagamento' => '2026-03-02']);
    aprovadoEm('2026-03-10', '50.00', $this->custo, [[$this->ana, '100.00']]); // sem data de pagamento

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/relatorios/resumo?de=2026-03&ate=2026-03&base=pagamento')
        ->assertOk()
        ->assertJsonPath('meta.base_descricao', 'Por data de pagamento')
        ->assertJsonPath('meta.sem_data_pagamento', 1)
        ->assertJsonPath('data.0.investimento', '100.00');

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/relatorios/resumo?de=2026-03&ate=2026-03')
        ->assertJsonPath('data.0.investimento', '50.00')
        ->assertJsonPath('meta.sem_data_pagamento', 0);
});

it('RN-06: ajuste entra no mês da SUA competência, não no do original', function (): void {
    $original = aprovadoEm('2026-02-10', '500.00', $this->custo, [[$this->ana, '100.00']]);
    Lancamento::factory()->competencia('2026-03-01')->valor('-50.00')->aprovado()->comRateio([[$this->ana, '100.00']])
        ->create(['tipo_id' => $this->custo->id, 'origem' => 'AJUSTE', 'ajusta_lancamento_id' => $original->id]);

    $linhas = entrarComo(PapelUsuario::Consulta)->getJson('/api/v1/relatorios/resumo?de=2026-02&ate=2026-03')->json('data');

    expect(collect($linhas)->keyBy('mes')->map(fn ($l) => $l['investimento'])->all())
        ->toBe(['2026-02' => '500.00', '2026-03' => '-50.00']);
});

it('RN-08: evolução mostra todos os meses, os vazios com zero e ROI null', function (): void {
    aprovadoEm('2026-01-10', '100.00', $this->custo, [[$this->ana, '100.00']]);
    aprovadoEm('2026-03-10', '300.00', $this->retorno, [[$this->ana, '100.00']]);

    $serie = entrarComo(PapelUsuario::Consulta)
        ->getJson("/api/v1/relatorios/evolucao/{$this->ana->id}?de=2026-01&ate=2026-04")
        ->assertOk()
        ->json('data');

    expect(array_column($serie, 'mes'))->toBe(['2026-01', '2026-02', '2026-03', '2026-04'])
        ->and($serie[1])->toBe(['mes' => '2026-02', 'investimento' => '0.00', 'retorno' => '0.00', 'saldo' => '0.00', 'roi' => null])
        ->and($serie[0]['roi'])->toBe('-1.0000')
        ->and($serie[2]['retorno'])->toBe('300.00');
});

it('RN-09: ranking por ROI desc, null por último, empate por saldo', function (): void {
    $caio = Funcionario::factory()->create(['nome' => 'Caio Exemplo']);
    $duda = Funcionario::factory()->create(['nome' => 'Duda Exemplo']);
    // Ana: ROI 1.0 (100 → 200). Bia: ROI 1.0 com saldo maior (200 → 400). Caio: sem investimento. Duda: ROI -0.5.
    aprovadoEm('2026-03-01', '100.00', $this->custo, [[$this->ana, '100.00']]);
    aprovadoEm('2026-03-02', '200.00', $this->retorno, [[$this->ana, '100.00']]);
    aprovadoEm('2026-03-01', '200.00', $this->custo, [[$this->bia, '100.00']]);
    aprovadoEm('2026-03-02', '400.00', $this->retorno, [[$this->bia, '100.00']]);
    aprovadoEm('2026-03-03', '999.00', $this->retorno, [[$caio, '100.00']]);
    aprovadoEm('2026-03-01', '100.00', $this->custo, [[$duda, '100.00']]);
    aprovadoEm('2026-03-02', '50.00', $this->retorno, [[$duda, '100.00']]);

    $ranking = entrarComo(PapelUsuario::Consulta)->getJson('/api/v1/relatorios/ranking?de=2026-03&ate=2026-03')->json('data');

    expect(array_column($ranking, 'funcionario_id'))->toBe([$this->bia->id, $this->ana->id, $duda->id, $caio->id])
        ->and(array_column($ranking, 'posicao'))->toBe([1, 2, 3, 4])
        ->and($ranking[3]['roi'])->toBeNull();
});

it('RN-10: totais por tipo somam o período e filtram por direção', function (): void {
    aprovadoEm('2026-03-01', '1000.00', $this->custo, [[$this->ana, '50.00'], [$this->bia, '50.00']]);
    aprovadoEm('2026-03-15', '500.00', $this->custo, [[$this->ana, '100.00']]);
    aprovadoEm('2026-03-20', '700.00', $this->retorno, [[$this->bia, '100.00']]);

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/relatorios/totais-por-tipo?de=2026-03&ate=2026-03')
        ->assertOk()
        ->assertJsonPath('data.0', ['tipo_id' => $this->custo->id, 'tipo' => 'Salário', 'direcao' => 'CUSTO', 'quantidade' => 2, 'total' => '1500.00'])
        ->assertJsonPath('data.1.total', '700.00');

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/relatorios/totais-por-tipo?de=2026-03&ate=2026-03&direcao=RETORNO')
        ->assertJsonCount(1, 'data');
});

it('RN-17: CSV com BOM, ponto e vírgula, decimal com vírgula e data dd/mm; totais batem com o JSON', function (): void {
    aprovadoEm('2026-03-10', '1234.56', $this->custo, [[$this->ana, '100.00']]);
    aprovadoEm('2026-03-11', '1500.00', $this->retorno, [[$this->ana, '100.00']]);

    $resposta = entrarComo(PapelUsuario::Consulta)->get('/api/v1/relatorios/resumo?de=2026-03&ate=2026-03&formato=csv');

    $resposta->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv = $resposta->getContent();

    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('Mês;Funcionário;Investimento;Retorno;Saldo;ROI')
        ->and($csv)->toContain('03/2026;"Ana Exemplo";1234,56;1500,00;265,44;0,2150')
        ->not->toContain('cpf');
});

it('RN-17: célula que começa com = vira texto (sem fórmula no Excel)', function (): void {
    $this->ana->update(['nome' => '=HYPERLINK("x")']);
    aprovadoEm('2026-03-10', '10.00', $this->custo, [[$this->ana, '100.00']]);

    $csv = entrarComo(PapelUsuario::Consulta)->get('/api/v1/relatorios/ranking?de=2026-03&ate=2026-03&formato=csv')->getContent();

    expect($csv)->toContain("'=HYPERLINK");
});

it('valida o período: mês final antes do inicial → 422', function (): void {
    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/relatorios/resumo?de=2026-05&ate=2026-03')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ate');
});

it('sem login → 401', function (): void {
    $this->getJson('/api/v1/relatorios/resumo')->assertUnauthorized();
});

it('RN-11: dashboard traz os 4 cards, pendências e ranking do mês', function (): void {
    aprovadoEm('2026-03-10', '1000.00', $this->custo, [[$this->ana, '100.00']]);
    aprovadoEm('2026-03-12', '1100.00', $this->retorno, [[$this->ana, '100.00']]);
    Lancamento::factory()->competencia('2026-03-15')->create(); // rascunho pendente

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/dashboard?mes=2026-03')
        ->assertOk()
        ->assertJsonPath('data.mes', '2026-03')
        ->assertJsonPath('data.investimento', '1000.00')
        ->assertJsonPath('data.retorno', '1100.00')
        ->assertJsonPath('data.saldo', '100.00')
        ->assertJsonPath('data.roi', '0.1000')
        ->assertJsonPath('data.rascunhos_pendentes', 1)
        ->assertJsonPath('data.fechado', false)
        ->assertJsonPath('data.ranking.0.funcionario_id', $this->ana->id);
});

it('RN-11: mês sem lançamento → zeros e ROI null', function (): void {
    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/dashboard?mes=2026-03')
        ->assertOk()
        ->assertJsonPath('data.investimento', '0.00')
        ->assertJsonPath('data.roi', null);
});

it('Spec 08 RN-14: campo extraído "123.45" e final "123.40" conta 1 correção; campo preenchido do zero não conta', function (): void {
    $usuario = User::factory()->create();
    $lancamento = Lancamento::factory()->create(['criado_por' => $usuario->id]);
    DB::table('documentos')->insert([
        'uuid' => (string) Str::uuid(),
        'formato' => 'PDF',
        'nome_original' => 'nota.pdf',
        'sha256' => str_repeat('a', 64),
        'storage_path' => 'documentos/x.pdf',
        'mime' => 'application/pdf',
        'tamanho_bytes' => 10,
        'status' => 'APROVADO',
        'enviado_por' => $usuario->id,
        'lancamento_id' => $lancamento->id,
        'extracao' => json_encode(['final' => [
            'aprovado_em' => now()->subDays(2)->toIso8601String(),
            'campos' => [
                'valor_total' => ['extraido' => '123.45', 'final' => '123.40', 'fonte' => 'PdfTextLayerExtractor'],
                'emitente_cnpj' => ['extraido' => '31287465000107', 'final' => '31287465000107', 'fonte' => 'PdfTextLayerExtractor'],
                'data_emissao' => ['extraido' => null, 'final' => '2026-03-01', 'fonte' => null],
            ],
        ]]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $taxa = entrarComo(PapelUsuario::Consulta)->getJson('/api/v1/dashboard?mes=2026-03')->json('data.taxa_correcao');

    expect($taxa['geral'])->toBe(['extraidos' => 2, 'corrigidos' => 1, 'taxa' => '0.5000'])
        ->and(collect($taxa['por_campo'])->keyBy('campo')['valor_total']['corrigidos'])->toBe(1)
        ->and($taxa['por_fonte'][0])->toMatchArray(['fonte' => 'PdfTextLayerExtractor', 'extraidos' => 2, 'corrigidos' => 1]);
});
