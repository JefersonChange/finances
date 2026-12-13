<?php

declare(strict_types=1);

/*
 * O QUE É: a matriz de permissões da Spec 01 (seção 3) como teste: cada endpoint × cada papel.
 * PROVA: [Spec 01 RN-05] quem decide é o backend: papel sem permissão recebe 403; papel com
 *   permissão NUNCA recebe 403 (pode receber 200, 201, 409 ou 422, conforme os dados).
 * COMO LER: cada linha do dataset é "endpoint → papéis que PODEM". Os outros papéis recebem 403.
 */

use App\Enums\PapelUsuario;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\TipoLancamento;

dataset('matriz', [
    'listar funcionários' => ['GET', fn (): string => '/api/v1/funcionarios', ['admin', 'revisor', 'consulta']],
    'criar funcionário' => ['POST', fn (): string => '/api/v1/funcionarios', ['admin']],
    'excluir funcionário' => ['DELETE', fn (): string => '/api/v1/funcionarios/'.Funcionario::factory()->create()->id, ['admin']],
    'listar tipos' => ['GET', fn (): string => '/api/v1/tipos-lancamento', ['admin', 'revisor', 'consulta']],
    'criar tipo' => ['POST', fn (): string => '/api/v1/tipos-lancamento', ['admin']],
    'listar lançamentos' => ['GET', fn (): string => '/api/v1/lancamentos', ['admin', 'revisor', 'consulta']],
    'criar lançamento' => ['POST', fn (): string => '/api/v1/lancamentos', ['admin', 'revisor']],
    'editar rascunho' => ['PATCH', fn (): string => '/api/v1/lancamentos/'.Lancamento::factory()->create()->id, ['admin', 'revisor']],
    'aprovar' => ['POST', fn (): string => '/api/v1/lancamentos/'.Lancamento::factory()->rateioInteiro()->create()->id.'/aprovar', ['admin', 'revisor']],
    'rejeitar' => ['POST', fn (): string => '/api/v1/lancamentos/'.Lancamento::factory()->create()->id.'/rejeitar', ['admin', 'revisor']],
    'desaprovar' => ['POST', fn (): string => '/api/v1/lancamentos/'.Lancamento::factory()->aprovado()->rateioInteiro()->create()->id.'/desaprovar', ['admin']],
    'ajustar' => ['POST', fn (): string => '/api/v1/lancamentos/'.Lancamento::factory()->aprovado()->rateioInteiro()->create()->id.'/ajustar', ['admin', 'revisor']],
    'aprovar em lote' => ['POST', fn (): string => '/api/v1/lancamentos/aprovar-lote', ['admin', 'revisor']],
    'excluir rascunho' => ['DELETE', fn (): string => '/api/v1/lancamentos/'.Lancamento::factory()->create()->id, ['admin', 'revisor']],
    'listar usuários' => ['GET', fn (): string => '/api/v1/usuarios', ['admin']],
    'criar usuário' => ['POST', fn (): string => '/api/v1/usuarios', ['admin']],
    'ver auditoria' => ['GET', fn (): string => '/api/v1/auditoria', ['admin']],
    'excluir tipo' => ['DELETE', fn (): string => '/api/v1/tipos-lancamento/'.TipoLancamento::factory()->create()->id, ['admin']],
]);

it('respeita a matriz de permissões', function (string $metodo, Closure $url, array $podem, PapelUsuario $papel): void {
    $resposta = entrarComo($papel)->json($metodo, $url(), ['motivo' => 'Teste da matriz']);

    if (in_array($papel->value, $podem, true)) {
        expect($resposta->status())->not->toBe(403, "{$papel->value} deveria poder: {$metodo}");
    } else {
        $resposta->assertForbidden();
    }
})->with('matriz')->with([
    'admin' => PapelUsuario::Admin,
    'revisor' => PapelUsuario::Revisor,
    'consulta' => PapelUsuario::Consulta,
]);
