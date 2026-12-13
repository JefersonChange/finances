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

/**
 * Linhas da tabela do comando com as quantidades informadas (as outras OK com 0).
 *
 * @param  array<string, int>  $quebradas
 * @return list<list<string>>
 */
function linhasEsperadas(array $quebradas): array
{
    $descricoes = [
        'I1' => 'Todo lançamento APROVADO tem aprovado_por e aprovado_em',
        'I3' => 'A soma dos percentuais do rateio de cada lançamento é 100',
        'I4' => 'Todo lançamento APROVADO tem ao menos uma linha de rateio',
        'I5' => 'Toda coluna de dinheiro (valor*) é NUMERIC, nunca float',
    ];

    $linhas = [];
    foreach ($descricoes as $codigo => $descricao) {
        $n = $quebradas[$codigo] ?? 0;
        $linhas[] = [$codigo, $descricao, $n === 0 ? '<fg=green>OK</>' : '<fg=red>FALHOU</>', (string) $n];
    }

    foreach ([
        'I2' => 'Nenhuma tool MCP aprova: garantida por testes (F6)',
        'I6' => 'Documento duplicado não entra duas vezes: consulta entra na F3 (tabela documentos)',
        'I7' => 'Mês fechado não muda: consulta do hash dos snapshots entra na F5',
        'I8' => 'Números do MCP vêm de SQL: garantida por testes (F6)',
        'I9' => 'Nenhum CPF/CNPJ sai pelo MCP: garantida por testes (F6)',
        'I10' => 'ROI com investimento zero é null: garantida por teste (tests/Feature/Reports/RoiTest.php)',
    ] as $codigo => $descricao) {
        $linhas[] = [$codigo, $descricao, '<fg=gray>—</>', '—'];
    }

    return $linhas;
}
