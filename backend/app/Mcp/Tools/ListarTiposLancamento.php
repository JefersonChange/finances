<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\DirecaoLancamento;
use App\Mcp\Resources\McpTipoLancamentoResource;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * O QUE É: tool `listar_tipos_lancamento`: os tipos (Anuidade, Mensalidade, Cashback...) com a
 *   direção de cada um (CUSTO ou RETORNO).
 * POR QUE EXISTE: [Spec 12 RN-04] o modelo precisa do `tipo_id` para criar um rascunho; a direção
 *   mora no tipo (Spec 03 RN-06), então é o tipo que diz se o lançamento é custo ou retorno.
 * QUEM USA: FinancesServer.
 * CONCEITOS:
 *   - Sem paginação: são poucos tipos (cadastro pequeno, mantido pelo admin).
 * VEJA TAMBÉM: app/Mcp/Resources/McpTipoLancamentoResource.php.
 */
#[Name('listar_tipos_lancamento')]
#[Title('Listar tipos de lançamento')]
#[Description('Lista os tipos de lançamento com id, nome, direção (CUSTO ou RETORNO) e se está ativo. A direção do tipo define se o lançamento é custo ou retorno. Filtros opcionais: direcao, ativo.')]
#[IsReadOnly]
final class ListarTiposLancamento extends FerramentaMcp
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'direcao' => $schema->string()->enum(DirecaoLancamento::valores())->description('CUSTO ou RETORNO.'),
            'ativo' => $schema->boolean()->description('true = só ativos; false = só inativos; omita para todos.'),
        ];
    }

    protected function executar(Request $request, User $usuario): array
    {
        Gate::forUser($usuario)->authorize('viewAny', TipoLancamento::class);

        $entrada = $this->validar($request, [
            'direcao' => ['nullable', Rule::enum(DirecaoLancamento::class)],
            'ativo' => ['nullable', 'boolean'],
        ]);

        $tipos = TipoLancamento::query()
            ->when($entrada->filled('direcao'), fn ($q) => $q->where('direcao', $entrada->string('direcao')->toString()))
            ->when($entrada->filled('ativo'), fn ($q) => $q->where('ativo', $entrada->boolean('ativo')))
            ->orderBy('nome')
            ->orderBy('id')
            ->get();

        return ['tipos' => McpTipoLancamentoResource::collection($tipos)->resolve()];
    }
}
