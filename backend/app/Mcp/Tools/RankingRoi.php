<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\User;
use App\Reports\FiltroRelatorio;
use App\Reports\RankingRoi as RelatorioRankingRoi;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * O QUE É: tool `ranking_roi`: os itens ordenados pelo ROI no período (maior primeiro).
 * POR QUE EXISTE: [Spec 12 RN-04] "quais itens deram mais retorno?" respondida pelo banco.
 * QUEM USA: FinancesServer.
 * CONCEITOS:
 *   - [Invariante I8] [ADR 5] Chama o mesmo relatório da tela (App\Reports\RankingRoi): ordem, somas
 *     e ROI calculados em SQL. Empate: maior saldo, depois nome.
 *   - `limite`: padrão 10, máximo 100.
 * VEJA TAMBÉM: app/Reports/RankingRoi.php.
 */
#[Name('ranking_roi')]
#[Title('Ranking de ROI')]
#[Description('Ranking dos itens por ROI no período (maior primeiro; itens sem investimento, com roi null, vão para o fim). Só lançamentos aprovados, pela data de competência. Parâmetros: de e ate (AAAA-MM), limite (padrão 10, máximo 100).')]
#[IsReadOnly]
final class RankingRoi extends FerramentaMcp
{
    public function __construct(private readonly RelatorioRankingRoi $ranking) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'de' => $schema->string()->pattern('^\d{4}-\d{2}$')->required()->description('Mês inicial, AAAA-MM.'),
            'ate' => $schema->string()->pattern('^\d{4}-\d{2}$')->required()->description('Mês final, AAAA-MM.'),
            'limite' => $schema->integer()->min(1)->max(100)->description('Quantos itens devolver (padrão 10).'),
        ];
    }

    protected function executar(Request $request, User $usuario): array
    {
        // Sem Policy específica: relatórios são visíveis a todos os papéis (Spec 01, matriz).
        $entrada = $this->validar($request, [
            'de' => ['required', 'date_format:Y-m'],
            'ate' => ['required', 'date_format:Y-m', 'after_or_equal:de'],
            'limite' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $de = $entrada->string('de')->toString();
        $ate = $entrada->string('ate')->toString();

        $linhas = $this->ranking->executar(
            FiltroRelatorio::deMeses($de, $ate),
            $entrada->integer('limite', 10),
        );

        return [
            'periodo' => ['de' => $de, 'ate' => $ate],
            'base' => FiltroRelatorio::BASE_COMPETENCIA,
            'ranking' => array_map(fn (array $l): array => [
                'posicao' => $l['posicao'],
                'item' => ['id' => $l['item_id'], 'nome' => $l['item']],
                'investimento' => $l['investimento'],
                'retorno' => $l['retorno'],
                'saldo' => $l['saldo'],
                'roi' => $l['roi'],
            ], $linhas),
        ];
    }
}
