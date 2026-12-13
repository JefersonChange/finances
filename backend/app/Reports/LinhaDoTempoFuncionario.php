<?php

declare(strict_types=1);

namespace App\Reports;

use App\Enums\StatusLancamento;
use App\Models\Funcionario;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: os lançamentos APROVADOS de um funcionário, com o percentual e o valor da parte dele.
 * POR QUE EXISTE: Spec 02 seção 7 (`GET /funcionarios/{id}/linha-do-tempo?de=&ate=`).
 * QUEM USA: FuncionarioController::linhaDoTempo.
 * CONCEITOS:
 *   - [ADR 5] Os números vêm do SQL: `valor_parte` sai da view partes_rateio (Spec 04 RN-11).
 *   - Só APROVADO: rascunho é proposta e não conta (ADR 1).
 *   - Valores saem como STRING (o PDO do Postgres entrega NUMERIC como texto), nunca float (I5).
 */
final class LinhaDoTempoFuncionario
{
    /**
     * @return list<array{lancamento_id: int, data_competencia: string, descricao: string, tipo: string, direcao: string, origem: string, valor: string, percentual: string, valor_parte: string}>
     */
    public function executar(Funcionario $funcionario, ?string $de, ?string $ate): array
    {
        $linhas = DB::table('partes_rateio as p')
            ->join('lancamentos as l', 'l.id', '=', 'p.lancamento_id')
            ->join('tipos_lancamento as t', 't.id', '=', 'l.tipo_id')
            ->where('p.funcionario_id', $funcionario->id)
            ->where('l.status', StatusLancamento::Aprovado->value)
            ->when($de !== null, fn ($q) => $q->where('l.data_competencia', '>=', $de))
            ->when($ate !== null, fn ($q) => $q->where('l.data_competencia', '<=', $ate))
            ->orderByDesc('l.data_competencia')
            ->orderByDesc('l.id')
            ->get([
                'l.id as lancamento_id', 'l.data_competencia', 'l.descricao', 't.nome as tipo',
                't.direcao', 'l.origem', 'l.valor', 'p.percentual', 'p.valor_parte',
            ]);

        return array_values($linhas->map(fn (object $l): array => [
            'lancamento_id' => (int) self::texto($l->lancamento_id),
            'data_competencia' => self::texto($l->data_competencia),
            'descricao' => self::texto($l->descricao),
            'tipo' => self::texto($l->tipo),
            'direcao' => self::texto($l->direcao),
            'origem' => self::texto($l->origem),
            'valor' => self::texto($l->valor),
            'percentual' => self::texto($l->percentual),
            'valor_parte' => self::texto($l->valor_parte),
        ])->all());
    }

    /** Colunas de DB::table() chegam como `mixed`; aqui viram texto sem passar por float. */
    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }
}
