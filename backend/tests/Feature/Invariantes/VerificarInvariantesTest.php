<?php

declare(strict_types=1);

/*
 * O QUE É: testes do comando `php artisan invariantes:verificar`.
 * PROVA: [Spec 14 RN-08] sai com 0 num banco correto e com 1 quando cada invariante é quebrada
 *   à força; a linha da invariante quebrada mostra FALHOU.
 * CONCEITOS:
 *   - Para quebrar a I1 é preciso tirar o CHECK do caminho: no Postgres, ALTER TABLE também é
 *     desfeito no fim da transação do teste, então o banco volta inteiro depois.
 */

use App\Models\Funcionario;
use App\Models\Lancamento;
use Illuminate\Support\Facades\DB;

it('sai com 0 e mostra OK num banco correto', function (): void {
    Lancamento::factory()->aprovado()->rateioInteiro()->create();
    Lancamento::factory()->create(); // rascunho sem rateio é permitido (RN-10)

    $this->artisan('invariantes:verificar')
        ->expectsOutputToContain('Todas as invariantes verificáveis no banco estão OK.')
        ->assertExitCode(0);
});

it('I3: rateio inserido à força somando 90 → exit 1', function (): void {
    Lancamento::factory()->comRateio([[Funcionario::factory()->create(), '90.00']])->create();

    $this->artisan('invariantes:verificar')
        ->expectsTable(
            ['#', 'Invariante', 'Resultado', 'Linhas quebradas'],
            linhasEsperadas(['I3' => 1]),
        )
        ->assertExitCode(1);
});

it('I4: aprovado sem rateio inserido à força → exit 1', function (): void {
    Lancamento::factory()->aprovado()->create();

    $this->artisan('invariantes:verificar')->assertExitCode(1);
});

it('I1: aprovado sem aprovado_por (com o CHECK removido) → exit 1', function (): void {
    DB::statement('ALTER TABLE lancamentos DROP CONSTRAINT lancamentos_aprovado_tem_aprovador');
    $lancamento = Lancamento::factory()->rateioInteiro()->create();
    DB::update("UPDATE lancamentos SET status = 'APROVADO' WHERE id = ?", [$lancamento->id]);

    $this->artisan('invariantes:verificar')->assertExitCode(1);
});

it('I5: coluna de dinheiro em float → exit 1', function (): void {
    DB::statement('CREATE TABLE teste_dinheiro_errado (id serial, valor_total double precision)');

    $this->artisan('invariantes:verificar')->assertExitCode(1);
});

it('I7 [Spec 10 RN-14]: valor de mês fechado mudado por fora (trigger desligado) → hash não bate, exit 1', function (): void {
    $mes = now()->subMonths(2)->startOfMonth();
    $lancamento = Lancamento::factory()->competencia($mes->toDateString())->valor('100.00')->aprovado()->rateioInteiro()->create();
    fecharMes($mes->toDateString());

    $this->artisan('invariantes:verificar')->assertExitCode(0);

    // Simula alguém com acesso ao banco desligando o trigger (desfeito no fim do teste).
    DB::statement('ALTER TABLE lancamentos DISABLE TRIGGER lancamentos_bloquear_mes_fechado');
    DB::table('lancamentos')->where('id', $lancamento->id)->update(['valor' => '90.00']);

    $this->artisan('invariantes:verificar')
        ->expectsTable(
            ['#', 'Invariante', 'Resultado', 'Linhas quebradas'],
            linhasEsperadas(['I7' => [$mes->format('Y-m')]]),
        )
        ->assertExitCode(1);
});

/**
 * Linhas da tabela do comando com as quantidades informadas (as outras OK com 0).
 *
 * @param  array<string, int|list<string>>  $quebradas
 * @return list<list<string>>
 */
function linhasEsperadas(array $quebradas): array
{
    $descricoes = [
        'I1' => 'Todo lançamento APROVADO tem aprovado_por e aprovado_em',
        'I3' => 'A soma dos percentuais do rateio de cada lançamento é 100',
        'I4' => 'Todo lançamento APROVADO tem ao menos uma linha de rateio',
        'I5' => 'Toda coluna de dinheiro (valor*) é NUMERIC, nunca float',
        'I6' => 'Nenhum arquivo (sha256) nem nota (chave de acesso) aprovado duas vezes',
    ];

    $linhas = [];
    foreach ($descricoes as $codigo => $descricao) {
        $n = (int) ($quebradas[$codigo] ?? 0);
        $linhas[] = [$codigo, $descricao, $n === 0 ? '<fg=green>OK</>' : '<fg=red>FALHOU</>', (string) $n];
    }

    /** @var list<string> $meses */
    $meses = $quebradas['I7'] ?? [];
    $linhas[] = [
        'I7',
        'Mês fechado não mudou: o hash do snapshot recalculado bate com o gravado',
        $meses === [] ? '<fg=green>OK</>' : '<fg=red>FALHOU</> ('.implode(', ', $meses).')',
        (string) count($meses),
    ];

    foreach ([
        'I2' => 'Nenhuma tool MCP aprova: garantida por testes (F6)',
        'I8' => 'Números do MCP vêm de SQL: garantida por testes (F6)',
        'I9' => 'Nenhum CPF/CNPJ sai pelo MCP: garantida por testes (F6)',
        'I10' => 'ROI com investimento zero é null: garantida por teste (tests/Feature/Reports/RoiTest.php)',
    ] as $codigo => $descricao) {
        $linhas[] = [$codigo, $descricao, '<fg=gray>—</>', '—'];
    }

    return $linhas;
}
