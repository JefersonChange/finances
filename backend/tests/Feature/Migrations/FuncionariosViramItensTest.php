<?php

declare(strict_types=1);

/*
 * O QUE É: teste da migration que converte funcionários + rateios em itens (fase FI, ADR 12).
 * PROVA: [Spec 02, seção 10, "Saída das tabelas antigas"]: lançamento rateado 70/30 fica com o
 *   item de maior percentual; rascunho sem rateio vai para "A classificar"; nome repetido continua
 *   único; com mês fechado a conversão é recusada e nada muda.
 * CONCEITOS:
 *   - A base de teste já está migrada (as tabelas antigas não existem mais). Por isso o teste monta
 *     uma cópia MÍNIMA do estado antigo num schema separado (`migracao_fi`) e põe esse schema na
 *     frente do search_path: o SQL da migration, sem schema explícito, cai nas tabelas de mentira.
 *   - [Laravel] RefreshDatabase envolve cada teste numa transação desfeita no fim. No Postgres, DDL
 *     (CREATE SCHEMA, CREATE TABLE) também é desfeito, então nada sobra depois do teste.
 *   - f_unaccent continua vindo do schema public (está depois no search_path).
 * VEJA TAMBÉM: database/migrations/2026_12_17_100000_funcionarios_viram_itens.php.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function migracaoFuncionariosParaItens(): Migration
{
    /** @var Migration */
    return require database_path('migrations/2026_12_17_100000_funcionarios_viram_itens.php');
}

beforeEach(function (): void {
    DB::unprepared(<<<'SQL'
        CREATE SCHEMA migracao_fi;
        SET LOCAL search_path TO migracao_fi, public;

        CREATE TABLE periodos_fechados (competencia date PRIMARY KEY);
        CREATE TABLE funcionarios (
            id bigint PRIMARY KEY, nome varchar(150) NOT NULL, cargo varchar(100) NULL,
            ativo boolean NOT NULL DEFAULT true, created_at timestamptz NULL, updated_at timestamptz NULL
        );
        CREATE TABLE lancamentos (id bigint PRIMARY KEY, data_competencia date NOT NULL);
        CREATE TABLE rateios (
            lancamento_id bigint NOT NULL, funcionario_id bigint NOT NULL, percentual numeric(5,2) NOT NULL
        );
        CREATE VIEW partes_rateio AS SELECT * FROM rateios;

        -- Dados fictícios (CLAUDE.md): nada de nome real.
        INSERT INTO funcionarios (id, nome, cargo, ativo) VALUES
            (1, 'Ana Exemplo', 'Vendedora', true),
            (2, 'Bruno Exemplo', NULL, false),
            (3, ' ana exemplo ', NULL, true);
        INSERT INTO lancamentos (id, data_competencia) VALUES
            (10, '2026-03-01'), (11, '2026-03-01'), (12, '2026-03-01');
        INSERT INTO rateios VALUES
            (10, 1, 70.00), (10, 2, 30.00),   -- 70/30: fica com a Ana
            (11, 2, 50.00), (11, 1, 50.00);   -- empate: menor funcionario_id (Ana, id 1)
        -- O lançamento 12 não tem rateio (rascunho incompleto).
    SQL);
});

it('converte: maior percentual vence, empate vai para o menor id, sem rateio vai para "A classificar"', function (): void {
    migracaoFuncionariosParaItens()->up();

    $itemDe = fn (int $lancamento): string => (string) DB::scalar(
        'SELECT i.nome FROM lancamentos l JOIN itens i ON i.id = l.item_id WHERE l.id = ?',
        [$lancamento],
    );

    expect($itemDe(10))->toBe('Ana Exemplo')
        ->and($itemDe(11))->toBe('Ana Exemplo')
        ->and($itemDe(12))->toBe('A classificar');
});

it('converte: cargo vira descrição, ativo é mantido e nome repetido ganha o id no fim', function (): void {
    migracaoFuncionariosParaItens()->up();

    $itens = collect(DB::select('SELECT nome, descricao, ativo FROM itens ORDER BY id'))
        ->map(fn (object $i): array => (array) $i)
        ->all();

    expect($itens)->toBe([
        ['nome' => 'Ana Exemplo', 'descricao' => 'Vendedora', 'ativo' => true],
        ['nome' => 'Bruno Exemplo', 'descricao' => null, 'ativo' => false],
        ['nome' => 'ana exemplo (#3)', 'descricao' => null, 'ativo' => true],
        ['nome' => 'A classificar', 'descricao' => 'Criado na conversão de funcionários para itens (ADR 12): rascunhos que não tinham rateio.', 'ativo' => true],
    ]);
});

it('converte: as tabelas antigas somem e item_id fica NOT NULL (I3)', function (): void {
    migracaoFuncionariosParaItens()->up();

    $existe = fn (string $tabela): bool => DB::scalar('SELECT to_regclass(?) IS NOT NULL', ["migracao_fi.{$tabela}"]) === true;
    $anulavel = DB::scalar(
        "SELECT is_nullable FROM information_schema.columns
         WHERE table_schema = 'migracao_fi' AND table_name = 'lancamentos' AND column_name = 'item_id'"
    );

    expect($existe('rateios'))->toBeFalse()
        ->and($existe('partes_rateio'))->toBeFalse()
        ->and($existe('funcionarios'))->toBeFalse()
        ->and($existe('itens'))->toBeTrue()
        ->and($anulavel)->toBe('NO');
});

it('[Invariante I7] com mês fechado, a conversão é recusada', function (): void {
    DB::insert("INSERT INTO migracao_fi.periodos_fechados VALUES ('2026-02-01')");

    expect(fn () => migracaoFuncionariosParaItens()->up())
        ->toThrow(QueryException::class, 'Há meses fechados');
});
