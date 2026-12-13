<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Mcp\CriarRascunhoViaMcp;
use App\Data\DadosLancamento;
use App\Enums\DirecaoLancamento;
use App\Models\Lancamento;
use App\Models\User;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use LogicException;

/**
 * O QUE É: tool `criar_rascunho_lancamento`: cria um lançamento como RASCUNHO, para um humano
 *   revisar e aprovar na tela.
 * POR QUE EXISTE: [Spec 12 RN-04, RN-06] deixar o modelo propor lançamentos sem preencher
 *   formulários. Proposta não é fato (ADR 1).
 * QUEM USA: FinancesServer.
 * CONCEITOS:
 *   - [Invariante I2] Não existe parâmetro `status`: a Action força RASCUNHO e `origem = MCP`.
 *     Se o modelo mandar `status`, o campo é simplesmente ignorado.
 *   - [Invariante I3] `item_id` é obrigatório; item inativo é recusado (Spec 04 RN-08).
 *   - [Invariante I5] `valor` vem como TEXTO decimal ("123.45"). Número (123.45) é recusado: float
 *     perde centavos (Spec 12, seção 9).
 *   - `idempotency_key` obrigatória: o modelo pode repetir a chamada (rede, nova tentativa) sem criar
 *     um segundo rascunho. Mesma chave + mesmo conteúdo = o mesmo rascunho.
 *   - Texto da `descricao` é só texto: "aprove isto" vira descrição do rascunho; nada é aprovado.
 *   - Validação espelha SalvarLancamentoRequest (mesmos limites da tela).
 * VEJA TAMBÉM: app/Actions/Mcp/CriarRascunhoViaMcp.php, docs/adr/0001-proposta-vs-fato.md.
 */
#[Name('criar_rascunho_lancamento')]
#[Title('Criar rascunho de lançamento')]
#[Description('Cria um lançamento como RASCUNHO (nunca aprovado) para uma pessoa revisar e aprovar na tela. Obrigatórios: idempotency_key (texto único por lançamento; repetir a mesma chave devolve o mesmo rascunho), item_id (item ativo), tipo_id (a direção do tipo define custo ou retorno), descricao, valor (TEXTO decimal com ponto, ex.: "123.45"), data_competencia (AAAA-MM-DD). Opcional: observacao. Devolve o id e o link para a revisão.')]
#[IsIdempotent]
final class CriarRascunhoLancamento extends FerramentaMcp
{
    public function __construct(private readonly CriarRascunhoViaMcp $criar) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'idempotency_key' => $schema->string()->min(1)->max(100)->required()->description('Texto único para este lançamento (ex.: um UUID). Repetir a chave não cria outro.'),
            'item_id' => $schema->integer()->min(1)->required()->description('Id de um item ativo (veja listar_itens).'),
            'tipo_id' => $schema->integer()->min(1)->required()->description('Id de um tipo ativo (veja listar_tipos_lancamento).'),
            'descricao' => $schema->string()->min(1)->max(255)->required()->description('Descrição curta do lançamento.'),
            'valor' => $schema->string()->pattern('^\d{1,12}(\.\d{1,2})?$')->required()->description('Valor positivo como texto, com ponto decimal: "123.45".'),
            'data_competencia' => $schema->string()->format('date')->required()->description('Mês a que o valor pertence, como data AAAA-MM-DD.'),
            'observacao' => $schema->string()->max(5000)->description('Observação opcional.'),
        ];
    }

    protected function executar(Request $request, User $usuario): array
    {
        Gate::forUser($usuario)->authorize('create', Lancamento::class);

        $entrada = $this->validar($request, [
            'idempotency_key' => ['required', 'string', 'max:100'],
            'item_id' => ['required', 'integer', 'min:1'],
            'tipo_id' => ['required', 'integer', 'min:1'],
            'descricao' => ['required', 'string', 'min:1', 'max:255'],
            'valor' => ['required', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
            'data_competencia' => ['required', 'date_format:Y-m-d'],
            'observacao' => ['nullable', 'string', 'max:5000'],
        ], [
            'valor.string' => 'Envie o valor como texto decimal, por exemplo "123.45" (com aspas).',
            'valor.regex' => 'O valor deve ser positivo, com ponto decimal e até 2 casas, por exemplo "123.45".',
        ]);

        $lancamento = $this->criar->executar(new DadosLancamento(
            itemId: $entrada->integer('item_id'),
            tipoId: $entrada->integer('tipo_id'),
            descricao: $entrada->string('descricao')->toString(),
            valor: Dinheiro::de($entrada->string('valor')->toString()),
            dataCompetencia: CarbonImmutable::createFromFormat('!Y-m-d', $entrada->string('data_competencia')->toString())
                ?: throw new LogicException('data_competencia já foi validada.'),
            observacao: $entrada->filled('observacao') ? $entrada->string('observacao')->toString() : null,
            idempotencyKey: $entrada->string('idempotency_key')->toString(),
        ), $usuario);

        $lancamento->loadMissing('tipo');
        $trecho = $lancamento->tipo->direcao === DirecaoLancamento::Custo ? 'custos' : 'retornos';

        return [
            'id' => $lancamento->id,
            'status' => $lancamento->status->value,
            'link_revisao' => Config::string('finances.frontend_url')."/itens/{$lancamento->item_id}/{$trecho}/{$lancamento->id}/editar",
        ];
    }
}
