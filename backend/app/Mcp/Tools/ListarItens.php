<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Resources\McpItemResource;
use App\Models\Item;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * O QUE É: tool `listar_itens`: os itens controlados (cartão, curso, carro...), com id, nome e ativo.
 * POR QUE EXISTE: [Spec 12 RN-04] o modelo precisa do `item_id` para consultar e criar rascunhos.
 * QUEM USA: FinancesServer.
 * CONCEITOS:
 *   - `busca` procura parte do nome sem ligar para acento (mesmo scope da tela, Item::filtrar).
 *   - Lista paginada: 50 por página (`pagina` começa em 1).
 * VEJA TAMBÉM: app/Mcp/Resources/McpItemResource.php.
 */
#[Name('listar_itens')]
#[Title('Listar itens')]
#[Description('Lista os itens controlados (ex.: cartão de crédito, curso, carro), com id, nome e se está ativo. Use o id nas outras ferramentas. Filtros opcionais: ativo, busca (parte do nome), pagina (50 por página).')]
#[IsReadOnly]
final class ListarItens extends FerramentaMcp
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'ativo' => $schema->boolean()->description('true = só ativos; false = só inativos; omita para todos.'),
            'busca' => $schema->string()->max(100)->description('Parte do nome do item (acentos não importam).'),
            'pagina' => $schema->integer()->min(1)->description('Página, começando em 1.'),
        ];
    }

    protected function executar(Request $request, User $usuario): array
    {
        Gate::forUser($usuario)->authorize('viewAny', Item::class);

        $entrada = $this->validar($request, [
            'ativo' => ['nullable', 'boolean'],
            'busca' => ['nullable', 'string', 'max:100'],
            'pagina' => ['nullable', 'integer', 'min:1'],
        ]);

        $pagina = Item::query()
            ->filtrar([
                'nome' => $entrada->filled('busca') ? $entrada->string('busca')->toString() : null,
                'ativo' => $entrada->filled('ativo') ? $entrada->boolean('ativo') : null,
            ])
            ->orderBy('nome')
            ->orderBy('id')
            ->paginate(self::POR_PAGINA, ['*'], 'pagina', $entrada->integer('pagina', 1));

        return [
            'itens' => McpItemResource::collection($pagina->getCollection())->resolve(),
            ...$this->paginacao($pagina),
        ];
    }
}
