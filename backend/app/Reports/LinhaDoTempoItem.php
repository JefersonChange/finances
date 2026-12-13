<?php

declare(strict_types=1);

namespace App\Reports;

use App\Enums\StatusLancamento;
use App\Models\Item;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: os lançamentos APROVADOS de um item (custos e retornos), do mais recente ao mais antigo.
 * POR QUE EXISTE: Spec 02 seção 7 (`GET /itens/{id}/linha-do-tempo?de=&ate=`).
 * QUEM USA: ItemController::linhaDoTempo.
 * CONCEITOS:
 *   - [ADR 5] Os números vêm do SQL. O valor é o do lançamento inteiro (ADR 12: sem rateio).
 *   - Só APROVADO: rascunho é proposta e não conta (ADR 1).
 *   - Valores saem como STRING (o PDO do Postgres entrega NUMERIC como texto), nunca float (I5).
 */
final class LinhaDoTempoItem
{
    /**
     * @return list<array{lancamento_id: int, data_competencia: string, descricao: string, tipo: string, direcao: string, origem: string, valor: string}>
     */
    public function executar(Item $item, ?string $de, ?string $ate): array
    {
        $linhas = DB::table('lancamentos as l')
            ->join('tipos_lancamento as t', 't.id', '=', 'l.tipo_id')
            ->where('l.item_id', $item->id)
            ->where('l.status', StatusLancamento::Aprovado->value)
            ->when($de !== null, fn ($q) => $q->where('l.data_competencia', '>=', $de))
            ->when($ate !== null, fn ($q) => $q->where('l.data_competencia', '<=', $ate))
            ->orderByDesc('l.data_competencia')
            ->orderByDesc('l.id')
            ->get([
                'l.id as lancamento_id', 'l.data_competencia', 'l.descricao', 't.nome as tipo',
                't.direcao', 'l.origem', 'l.valor',
            ]);

        return array_values($linhas->map(fn (object $l): array => [
            'lancamento_id' => (int) self::texto($l->lancamento_id),
            'data_competencia' => self::texto($l->data_competencia),
            'descricao' => self::texto($l->descricao),
            'tipo' => self::texto($l->tipo),
            'direcao' => self::texto($l->direcao),
            'origem' => self::texto($l->origem),
            'valor' => self::texto($l->valor),
        ])->all());
    }

    /** Colunas de DB::table() chegam como `mixed`; aqui viram texto sem passar por float. */
    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
