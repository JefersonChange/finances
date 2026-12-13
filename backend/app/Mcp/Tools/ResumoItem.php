<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Resources\McpItemResource;
use App\Models\Item;
use App\Models\User;
use App\Reports\FiltroRelatorio;
use App\Reports\RankingRoi;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * O QUE É: tool `resumo_item`: investimento, retorno, saldo e ROI de UM item num período de meses.
 * POR QUE EXISTE: [Spec 12 RN-04] a pergunta mais comum ("quanto gastei e quanto voltou do cartão
 *   este ano?") respondida com números do banco.
 * QUEM USA: FinancesServer.
 * CONCEITOS:
 *   - [Invariante I8] [Spec 12 RN-05] [ADR 5] Os totais vêm do SQL de RankingRoi filtrado pelo item:
 *     a mesma consulta (somas, saldo e ROI em SQL) dos relatórios da tela. Nada é somado em PHP.
 *   - Só lançamentos APROVADOS entram (proposta não é fato, ADR 1), pela data de competência.
 *   - Item sem lançamento aprovado no período → zeros e `roi: null` (I10: sem investimento, sem ROI).
 * VEJA TAMBÉM: app/Reports/RankingRoi.php, app/Reports/ResumoPorItemMes.php (mês a mês).
 */
#[Name('resumo_item')]
#[Title('Resumo do item')]
#[Description('Mostra investimento (custos), retorno, saldo (retorno − investimento) e ROI de um item num período de meses, contando só lançamentos aprovados, pela data de competência. Parâmetros: item_id, de e ate (AAAA-MM). Valores são texto decimal; roi é null quando não há investimento.')]
#[IsReadOnly]
final class ResumoItem extends FerramentaMcp
{
    public function __construct(private readonly RankingRoi $ranking) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'item_id' => $schema->integer()->min(1)->required()->description('Id do item (veja listar_itens).'),
            'de' => $schema->string()->pattern('^\d{4}-\d{2}$')->required()->description('Mês inicial, AAAA-MM.'),
            'ate' => $schema->string()->pattern('^\d{4}-\d{2}$')->required()->description('Mês final, AAAA-MM.'),
        ];
    }

    protected function executar(Request $request, User $usuario): array
    {
        $entrada = $this->validar($request, [
            'item_id' => ['required', 'integer', 'min:1'],
            'de' => ['required', 'date_format:Y-m'],
            'ate' => ['required', 'date_format:Y-m', 'after_or_equal:de'],
        ]);

        $item = Item::query()->find($entrada->integer('item_id'))
            ?? throw ValidationException::withMessages(['item_id' => 'Item não encontrado. Use listar_itens para ver os ids.']);
        Gate::forUser($usuario)->authorize('view', $item);

        $de = $entrada->string('de')->toString();
        $ate = $entrada->string('ate')->toString();
        $filtro = FiltroRelatorio::deMeses($de, $ate, FiltroRelatorio::BASE_COMPETENCIA, $item->id);
        $linha = $this->ranking->executar($filtro)[0] ?? null;

        return [
            'item' => (new McpItemResource($item))->resolve(),
            'periodo' => ['de' => $de, 'ate' => $ate],
            'base' => FiltroRelatorio::BASE_COMPETENCIA,
            'investimento' => $linha['investimento'] ?? '0.00',
            'retorno' => $linha['retorno'] ?? '0.00',
            'saldo' => $linha['saldo'] ?? '0.00',
            'roi' => $linha['roi'] ?? null,
        ];
    }
}
