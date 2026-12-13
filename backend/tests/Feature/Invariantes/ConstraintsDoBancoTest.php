<?php

declare(strict_types=1);

/*
 * O QUE É: prova que as constraints do banco barram dado inválido MESMO por SQL direto
 *   (sem passar por Action nem Model).
 * PROVA: [Invariante I1] (CHECK aprovado_tem_aprovador), [Invariante I3] (item_id NOT NULL e FK),
 *   [Invariante I5] (valor NUMERIC e sinal), [Spec 04 RN-14], [Spec 02 RN-02, RN-04] e [Spec 03 RN-02].
 * CONCEITOS:
 *   - Cada teste espera uma QueryException: o Postgres recusou o comando. Os testes rodam dentro
 *     de uma transação desfeita no fim (RefreshDatabase), então nada fica gravado.
 */

use App\Models\Item;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('I1: UPDATE direto para APROVADO sem aprovado_por falha no banco', function (): void {
    $rascunho = Lancamento::factory()->create();

    expect(fn () => DB::update("UPDATE lancamentos SET status = 'APROVADO' WHERE id = ?", [$rascunho->id]))
        ->toThrow(QueryException::class, 'lancamentos_aprovado_tem_aprovador');
});

it('I5/RN-14: INSERT com valor negativo e origem FORM falha no banco', function (): void {
    $tipo = TipoLancamento::factory()->create();

    expect(fn () => DB::insert(
        "INSERT INTO lancamentos (item_id, tipo_id, descricao, valor, data_competencia, origem, status, created_at, updated_at)
         VALUES (?, ?, 'x', -50.00, CURRENT_DATE, 'FORM', 'RASCUNHO', now(), now())",
        [Item::factory()->create()->id, $tipo->id],
    ))->toThrow(QueryException::class, 'lancamentos_valor_positivo_ou_ajuste');
});

it('RN-14: AJUSTE sem apontar para o original falha no banco', function (): void {
    $tipo = TipoLancamento::factory()->create();

    expect(fn () => DB::insert(
        "INSERT INTO lancamentos (item_id, tipo_id, descricao, valor, data_competencia, origem, status, created_at, updated_at)
         VALUES (?, ?, 'x', -50.00, CURRENT_DATE, 'AJUSTE', 'RASCUNHO', now(), now())",
        [Item::factory()->create()->id, $tipo->id],
    ))->toThrow(QueryException::class, 'lancamentos_ajuste_aponta_original');
});

it('I3: INSERT direto sem item falha no banco (NOT NULL)', function (): void {
    $tipo = TipoLancamento::factory()->create();

    expect(fn () => DB::insert(
        "INSERT INTO lancamentos (tipo_id, descricao, valor, data_competencia, origem, status, created_at, updated_at)
         VALUES (?, 'x', 10.00, CURRENT_DATE, 'FORM', 'RASCUNHO', now(), now())",
        [$tipo->id],
    ))->toThrow(QueryException::class, 'item_id');
});

it('I3/Spec 02 RN-04: DELETE direto de item com lançamento falha no banco (FK RESTRICT)', function (): void {
    $lancamento = Lancamento::factory()->create();

    expect(fn () => DB::delete('DELETE FROM itens WHERE id = ?', [$lancamento->item_id]))
        ->toThrow(QueryException::class, 'lancamentos_item_id_foreign');
});

it('Spec 02 RN-02: o UNIQUE normalizado barra dois itens com o mesmo nome', function (): void {
    Item::factory()->create(['nome' => 'Carro', 'nome_normalizado' => 'carro']);

    expect(fn () => Item::factory()->create(['nome' => 'CARRO', 'nome_normalizado' => 'carro']))
        ->toThrow(QueryException::class, 'itens_nome_normalizado_unico');
});

it('Spec 03 RN-02: o UNIQUE normalizado barra o mesmo nome na mesma direção', function (): void {
    TipoLancamento::factory()->custo()->chamado('Salário')->create();

    expect(fn () => TipoLancamento::factory()->custo()->chamado('salario')->create())
        ->toThrow(QueryException::class, 'tipos_lancamento_nome_unico_por_direcao');
});

it('toda constraint e índice único das tabelas do domínio tem comentário explicando o que protege (CLAUDE.md)', function (): void {
    // Tabelas do framework (users do Laravel, jobs, cache, sessões...) ficam de fora; as do domínio
    // entram nesta lista conforme as fases criam tabelas novas.
    $tabelas = "'itens', 'tipos_lancamento', 'lancamentos', 'periodos_fechados', 'documentos', 'documento_paginas'";
    $semComentario = DB::select(<<<SQL
        SELECT c.conname AS nome
        FROM pg_constraint c
        JOIN pg_class t ON t.oid = c.conrelid
        WHERE t.relname IN ({$tabelas})
          AND c.contype IN ('c', 'u')
          AND obj_description(c.oid, 'pg_constraint') IS NULL
        UNION
        SELECT i.relname
        FROM pg_index x
        JOIN pg_class i ON i.oid = x.indexrelid
        JOIN pg_class t ON t.oid = x.indrelid
        WHERE t.relname IN ({$tabelas})
          AND x.indisunique AND NOT x.indisprimary
          AND NOT EXISTS (SELECT 1 FROM pg_constraint c WHERE c.conindid = x.indexrelid)
          AND obj_description(i.oid, 'pg_class') IS NULL
    SQL);

    expect(array_column($semComentario, 'nome'))->toBe([]);
});
