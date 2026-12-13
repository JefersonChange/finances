<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\DirecaoLancamento;
use App\Enums\StatusLancamento;
use App\Mcp\Resources\McpLancamentoResource;
use App\Models\Lancamento;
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
 * O QUE É: tool `consultar_lancamentos`: lista lançamentos com filtros (item, tipo, direção, período
 *   de competência e status).
 * POR QUE EXISTE: [Spec 12 RN-04] responder "o que foi lançado" sem o modelo inventar números.
 * QUEM USA: FinancesServer.
 * CONCEITOS:
 *   - [Invariante I8] Os valores vêm do banco, linha a linha; a tool não soma nada. Para totais,
 *     o modelo deve usar `resumo_item` ou `ranking_roi` (somas em SQL).
 *   - Reaproveita o mesmo filtro da tela (Lancamento::filtrar). Período pela `data_competencia`.
 *   - Até 50 por página, do mais recente para o mais antigo.
 * VEJA TAMBÉM: app/Mcp/Resources/McpLancamentoResource.php (campos que saem).
 */
#[Name('consultar_lancamentos')]
#[Title('Consultar lançamentos')]
#[Description('Lista lançamentos (custos e retornos), do mais recente para o mais antigo, até 50 por página. Filtros opcionais: item_id, tipo_id, direcao (CUSTO/RETORNO), de e ate (AAAA-MM-DD, pela data de competência), status (RASCUNHO, APROVADO, REJEITADO), pagina. Não some valores por conta própria: para totais use resumo_item ou ranking_roi.')]
#[IsReadOnly]
final class ConsultarLancamentos extends FerramentaMcp
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'item_id' => $schema->integer()->min(1)->description('Id do item (veja listar_itens).'),
            'tipo_id' => $schema->integer()->min(1)->description('Id do tipo (veja listar_tipos_lancamento).'),
            'direcao' => $schema->string()->enum(DirecaoLancamento::valores())->description('CUSTO ou RETORNO.'),
            'de' => $schema->string()->format('date')->description('Data de competência inicial, AAAA-MM-DD.'),
            'ate' => $schema->string()->format('date')->description('Data de competência final, AAAA-MM-DD.'),
            'status' => $schema->string()->enum(StatusLancamento::valores())->description('RASCUNHO, APROVADO ou REJEITADO.'),
            'pagina' => $schema->integer()->min(1)->description('Página, começando em 1.'),
        ];
    }

    protected function executar(Request $request, User $usuario): array
    {
        Gate::forUser($usuario)->authorize('viewAny', Lancamento::class);

        $entrada = $this->validar($request, [
            'item_id' => ['nullable', 'integer', 'min:1'],
            'tipo_id' => ['nullable', 'integer', 'min:1'],
            'direcao' => ['nullable', Rule::enum(DirecaoLancamento::class)],
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
            'status' => ['nullable', Rule::enum(StatusLancamento::class)],
            'pagina' => ['nullable', 'integer', 'min:1'],
        ]);

        $pagina = Lancamento::query()
            ->with(['item', 'tipo'])
            ->filtrar([
                'item_id' => $entrada->filled('item_id') ? $entrada->integer('item_id') : null,
                'tipo_id' => $entrada->filled('tipo_id') ? $entrada->integer('tipo_id') : null,
                'direcao' => $entrada->filled('direcao') ? $entrada->string('direcao')->toString() : null,
                'de' => $entrada->filled('de') ? $entrada->string('de')->toString() : null,
                'ate' => $entrada->filled('ate') ? $entrada->string('ate')->toString() : null,
                'status' => $entrada->filled('status') ? $entrada->string('status')->toString() : null,
            ])
            ->orderByDesc('data_competencia')
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA, ['*'], 'pagina', $entrada->integer('pagina', 1));

        return [
            'lancamentos' => McpLancamentoResource::collection($pagina->getCollection())->resolve(),
            ...$this->paginacao($pagina),
        ];
    }
}
