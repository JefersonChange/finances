<?php

declare(strict_types=1);

/*
 * O QUE É: teste de contrato do MCP: snapshot do JSON de cada tool e da lista de tools.
 * PROVA: [Spec 12] RN-08 / [Invariante I9]: com CPF e CNPJ válidos em descrições, observações e no
 *   nome de um item, NENHUMA saída contém CPF/CNPJ válido. RN-07 / [Invariante I2]: nenhuma tool
 *   com nome de aprovar, rejeitar, excluir ou fechar.
 * CONCEITOS:
 *   - [Pest] toMatchSnapshot: na 1ª execução grava o JSON em tests/.pest/snapshots; depois compara.
 *     Mudou a saída de uma tool de propósito? Apague o snapshot dela, rode de novo e revise o diff
 *     no PR (Spec 12 RN-08: "Tool MCP nova ou alterada: atualize o snapshot").
 *   - Ids mudam a cada execução (sequências do banco); viram "#id" antes de comparar. Datas são
 *     fixas (travelTo).
 * NOTA: documentos FICTÍCIOS, gerados com DV calculado.
 */

use App\Enums\PapelUsuario;
use App\Enums\StatusDocumento;
use App\Mcp\Servers\FinancesServer;
use App\Mcp\Tools\ConsultarLancamentos;
use App\Mcp\Tools\CriarRascunhoLancamento;
use App\Mcp\Tools\ListarGrupos;
use App\Mcp\Tools\ListarItens;
use App\Mcp\Tools\ListarPendenciasRevisao;
use App\Mcp\Tools\ListarTiposLancamento;
use App\Mcp\Tools\RankingRoi;
use App\Mcp\Tools\RegistrarLacuna;
use App\Mcp\Tools\ResumoItem;
use App\Models\Grupo;
use App\Models\Item;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use App\Privacidade\SensitiveDataMasker;
use App\Support\Cpf;
use App\Support\ValidacoesFiscais;
use Carbon\CarbonImmutable;
use Laravel\Mcp\Server\Tool;
use Tests\Support\ApoioMcp;
use Tests\Support\DocumentosFicticios;

/**
 * Troca ids (que mudam a cada execução) por "#id", em qualquer nível.
 *
 * @param  array<array-key, mixed>  $dados
 * @return array<array-key, mixed>
 */
function semIds(array $dados): array
{
    foreach ($dados as $chave => $valor) {
        if (is_array($valor)) {
            $dados[$chave] = semIds($valor);
        } elseif (is_int($valor) && is_string($chave) && ($chave === 'id' || str_ends_with($chave, '_id'))) {
            $dados[$chave] = '#id';
        } elseif (is_string($valor) && $chave === 'link_revisao') {
            $dados[$chave] = (string) preg_replace('#/\d+(?=/)#', '/#id', $valor);
        }
    }

    return $dados;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'America/Sao_Paulo'));

    // Documentos válidos espalhados em todo texto livre que pode sair pelo MCP.
    $this->cpf = Cpf::gerarFicticio();
    $this->cnpj = ValidacoesFiscais::gerarCnpjFicticio();
    $this->cnpjAlfa = DocumentosFicticios::cnpjAlfanumerico();

    $this->usuario = ApoioMcp::usuario(PapelUsuario::Revisor);
    $this->item = Item::factory()->create(['nome' => 'Cartão do CNPJ '.DocumentosFicticios::cnpjFormatado($this->cnpj)]);
    $this->custo = TipoLancamento::factory()->custo()->chamado('Anuidade')->create();
    $retorno = TipoLancamento::factory()->retorno()->chamado('Cashback')->create();

    Lancamento::factory()->doItem($this->item)->aprovado()->competencia('2026-11-05')->valor('480.00')->create([
        'tipo_id' => $this->custo->id,
        'descricao' => 'Anuidade paga pelo CPF '.Cpf::formatar($this->cpf),
        'observacao' => "Observação com {$this->cnpjAlfa}",
    ]);
    Lancamento::factory()->doItem($this->item)->aprovado()->competencia('2026-11-20')->valor('120.50')->create([
        'tipo_id' => $retorno->id,
        'descricao' => "Cashback {$this->cpf}",
    ]);
    Lancamento::factory()->doItem($this->item)->competencia('2026-12-01')->valor('35.90')->create([
        'tipo_id' => $this->custo->id,
        'descricao' => "Rascunho do CNPJ {$this->cnpjAlfa}",
    ]);
    ApoioMcp::documento(User::factory()->revisor()->create(), StatusDocumento::AguardandoRevisao);
});

it('nenhuma tool devolve CPF/CNPJ válido e o JSON bate com o snapshot (RN-08, I9)', function (string $tool, Closure $argumentos): void {
    /** @var class-string<Tool> $tool */
    $resposta = FinancesServer::actingAs($this->usuario)->tool($tool, $argumentos->call($this));
    $resultado = ApoioMcp::resultado($resposta);
    $json = (string) json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $resposta->assertHasNoErrors();
    // I9: o masker não acha mais nada para mascarar (nem no texto, nem no structuredContent).
    expect((new SensitiveDataMasker)->mask($json))->toBe($json)
        ->and($json)->not->toContain($this->cpf)
        ->not->toContain($this->cnpj)
        ->not->toContain($this->cnpjAlfa)
        ->not->toContain(strtolower($this->cnpjAlfa));

    expect(json_encode(semIds(ApoioMcp::dados($resposta)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
        ->toMatchSnapshot();
})->with([
    'listar_itens' => [ListarItens::class, fn (): array => []],
    'listar_grupos' => [ListarGrupos::class, function (): array {
        $nome = 'Grupo do CPF '.Cpf::formatar($this->cpf);
        Grupo::factory()->create([
            'nome' => $nome,
            'nome_normalizado' => Grupo::normalizarNome($nome),
            'cor' => '#1D4ED8',
        ]);

        return [];
    }],
    'listar_tipos_lancamento' => [ListarTiposLancamento::class, fn (): array => []],
    'consultar_lancamentos' => [ConsultarLancamentos::class, fn (): array => []],
    'resumo_item' => [ResumoItem::class, fn (): array => ['item_id' => $this->item->id, 'de' => '2026-11', 'ate' => '2026-12']],
    'ranking_roi' => [RankingRoi::class, fn (): array => ['de' => '2026-11', 'ate' => '2026-12']],
    'listar_pendencias_revisao' => [ListarPendenciasRevisao::class, fn (): array => []],
    'criar_rascunho_lancamento' => [CriarRascunhoLancamento::class, fn (): array => [
        'idempotency_key' => 'snapshot-1',
        'item_id' => $this->item->id,
        'tipo_id' => $this->custo->id,
        'descricao' => "Reembolso ao CPF {$this->cpf}",
        'valor' => '10.00',
        'data_competencia' => '2026-12-10',
    ]],
    'registrar_lacuna' => [RegistrarLacuna::class, fn (): array => ['pergunta' => "Gastos do CPF {$this->cpf}?"]],
]);

it('a lista de tools bate com o snapshot e nenhuma aprova, rejeita, exclui ou fecha (RN-07, I2)', function (): void {
    /** @var list<class-string<Tool>> $classes */
    $classes = (new ReflectionClass(FinancesServer::class))->getDefaultProperties()['tools'];
    $tools = array_map(fn (string $classe): array => app($classe)->toArray(), $classes);
    $nomes = array_column($tools, 'name');

    expect($nomes)->toBe([
        'listar_itens',
        'listar_grupos',
        'listar_tipos_lancamento',
        'consultar_lancamentos',
        'resumo_item',
        'ranking_roi',
        'listar_pendencias_revisao',
        'criar_rascunho_lancamento',
        'registrar_lacuna',
    ]);
    foreach ($nomes as $nome) {
        expect($nome)->not->toMatch('/aprov|rejeit|exclu|delet|fech|close|approv|reject|remov/i');
    }
    // A tool de escrita não deixa escolher o status (em consultar_lancamentos, `status` é só filtro).
    $criar = collect($tools)->firstWhere('name', 'criar_rascunho_lancamento');
    expect(array_keys((array) $criar['inputSchema']['properties']))->not->toContain('status');

    expect(json_encode($tools, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toMatchSnapshot();
});
