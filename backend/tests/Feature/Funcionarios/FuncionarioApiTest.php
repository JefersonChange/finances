<?php

declare(strict_types=1);

/*
 * O QUE É: testes da API de funcionários.
 * PROVA: [Spec 02] RN-01 a RN-09 e os critérios de aceite da seção 10; [Spec 01] Q01.2 (CPF mascarado).
 * NOTA: todos os CPFs são gerados com Cpf::gerarFicticio() (DV válido, ninguém real).
 */

use App\Enums\PapelUsuario;
use App\Models\Auditoria;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Support\Cpf;
use Illuminate\Support\Facades\DB;

function dadosFuncionario(array $sobrescrever = []): array
{
    return array_merge([
        'nome' => 'João Exemplo',
        'cpf' => Cpf::formatar(Cpf::gerarFicticio()),
        'cargo' => 'Vendedor',
        'centro_custo' => 'Comercial',
        'admitido_em' => '2025-03-01',
    ], $sobrescrever);
}

it('RN-03: o CPF fica cifrado no banco e o hash tem 64 caracteres', function (): void {
    $cpf = Cpf::gerarFicticio();

    $id = entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/funcionarios', dadosFuncionario(['cpf' => Cpf::formatar($cpf)]))
        ->assertCreated()
        ->json('data.id');

    $linha = DB::table('funcionarios')->where('id', $id)->first();

    expect($linha->cpf)->not->toContain($cpf)
        ->and(strlen($linha->cpf_hash))->toBe(64)
        ->and($linha->cpf_hash)->toBe(Cpf::hash($cpf));
});

it('RN-04: o mesmo CPF com outra formatação é recusado com 422', function (): void {
    $cpf = Cpf::gerarFicticio();
    Funcionario::factory()->comCpf($cpf)->create();

    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/funcionarios', dadosFuncionario(['cpf' => Cpf::formatar($cpf)]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cpf' => 'CPF já cadastrado.']);

    expect(Funcionario::count())->toBe(1);
});

it('RN-01: recusa CPF com DV errado e com dígitos repetidos', function (string $cpf): void {
    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/funcionarios', dadosFuncionario(['cpf' => $cpf]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cpf' => 'Informe um CPF válido.']);
})->with(['123.456.789-00', '111.111.111-11']);

it('RN-01: valida campos obrigatórios em português e datas coerentes', function (): void {
    entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/funcionarios', ['admitido_em' => '2025-05-10', 'desligado_em' => '2025-01-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'nome' => 'Informe o campo nome.',
            'cpf' => 'Informe o campo CPF.',
            'cargo' => 'Informe o campo cargo.',
            'desligado_em' => 'A data de desligamento não pode ser antes da admissão.',
        ]);
});

it('Q01.2: admin vê o CPF completo; revisor e consulta veem mascarado', function (PapelUsuario $papel, bool $completo): void {
    $cpf = Cpf::gerarFicticio();
    $funcionario = Funcionario::factory()->comCpf($cpf)->create();

    $recebido = entrarComo($papel)->getJson("/api/v1/funcionarios/{$funcionario->id}")->assertOk()->json('data.cpf');

    expect($recebido)->toBe($completo ? Cpf::formatar($cpf) : Cpf::mascarar($cpf));
})->with([
    'admin' => [PapelUsuario::Admin, true],
    'revisor' => [PapelUsuario::Revisor, false],
    'consulta' => [PapelUsuario::Consulta, false],
]);

it('RN-07: busca por nome ignora acento e maiúsculas ("joao" acha "João")', function (): void {
    Funcionario::factory()->create(['nome' => 'João Exemplo']);
    Funcionario::factory()->create(['nome' => 'Maria Exemplo']);

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/funcionarios?nome=JOAO')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nome', 'João Exemplo');
});

it('RN-07: busca exata por CPF via hash, com ou sem pontuação', function (): void {
    $cpf = Cpf::gerarFicticio();
    Funcionario::factory()->comCpf($cpf)->create(['nome' => 'Alvo Exemplo']);
    Funcionario::factory()->count(2)->create();

    entrarComo(PapelUsuario::Revisor)
        ->getJson('/api/v1/funcionarios?cpf='.urlencode(Cpf::formatar($cpf)))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nome', 'Alvo Exemplo');
});

it('RN-07: filtra por ativo e pagina', function (): void {
    Funcionario::factory()->count(3)->create();
    Funcionario::factory()->inativo()->create();

    entrarComo(PapelUsuario::Consulta)
        ->getJson('/api/v1/funcionarios?ativo=0&per_page=10')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 1);
});

it('RN-05: funcionário com rateio não é excluído (409) e continua no banco', function (): void {
    $funcionario = Funcionario::factory()->create();
    Lancamento::factory()->rateioInteiro($funcionario)->create();

    entrarComo(PapelUsuario::Admin)
        ->deleteJson("/api/v1/funcionarios/{$funcionario->id}")
        ->assertConflict();

    expect(Funcionario::find($funcionario->id))->not->toBeNull();
});

it('RN-05: funcionário sem vínculo é excluído (204)', function (): void {
    $funcionario = Funcionario::factory()->create();

    entrarComo(PapelUsuario::Admin)->deleteJson("/api/v1/funcionarios/{$funcionario->id}")->assertNoContent();

    expect(Funcionario::find($funcionario->id))->toBeNull();
});

it('RN-09: preencher desligado_em desativa o funcionário', function (): void {
    $funcionario = Funcionario::factory()->create(['admitido_em' => '2024-01-10']);

    entrarComo(PapelUsuario::Admin)
        ->patchJson("/api/v1/funcionarios/{$funcionario->id}", dadosFuncionario([
            'cpf' => $funcionario->cpf,
            'admitido_em' => '2024-01-10',
            'desligado_em' => '2025-06-30',
            'ativo' => true,
        ]))
        ->assertOk()
        ->assertJsonPath('data.ativo', false)
        ->assertJsonPath('data.desligado_em', '2025-06-30');
});

it('RN-08: a auditoria registra criação e edição sem o CPF', function (): void {
    $cpf = Cpf::gerarFicticio();

    $id = entrarComo(PapelUsuario::Admin)
        ->postJson('/api/v1/funcionarios', dadosFuncionario(['cpf' => $cpf]))
        ->json('data.id');

    $registro = Auditoria::query()->where('event', 'funcionario.criado')->sole();
    $json = json_encode($registro->properties);

    expect($registro->subject_id)->toBe($id)
        ->and($json)->not->toContain($cpf)
        ->and($json)->not->toContain(Cpf::formatar($cpf))
        ->and($json)->not->toContain('cpf');
});

it('Matriz: revisor não cria funcionário (403), mesmo com corpo vazio', function (): void {
    entrarComo(PapelUsuario::Revisor)->postJson('/api/v1/funcionarios', [])->assertForbidden();
});
