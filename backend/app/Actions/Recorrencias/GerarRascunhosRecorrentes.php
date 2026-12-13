<?php

declare(strict_types=1);

namespace App\Actions\Recorrencias;

use App\Actions\Lancamentos\CriarRascunhoLancamento;
use App\Data\DadosLancamento;
use App\Data\LinhaRateio;
use App\Enums\OrigemLancamento;
use App\Models\Lancamento;
use App\Models\LancamentoRecorrente;
use App\Models\PeriodoFechado;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * O QUE É: cria os RASCUNHOS mensais de todas as recorrências ativas que já "venceram" até hoje.
 * POR QUE EXISTE: [Spec 09 RN-02 a RN-07, RN-10] o comando `recorrencias:gerar` (diário, 06:00) só
 *   chama esta Action. A regra fica aqui para ser testável sem o agendador.
 * QUEM USA: GerarRecorrencias (comando Artisan).
 * CONCEITOS:
 *   - [Invariante I1] cria SÓ rascunho, com `criado_por = NULL` (sistema). Quem aprova é uma pessoa.
 *   - [Spec 09 RN-03] recupera meses perdidos (servidor desligado): percorre do mês do início
 *     até o mês de hoje. Mês FECHADO é pulado com aviso no log (I7: não se cria nada nele).
 *   - [Spec 09 RN-05] idempotência: se já existe lançamento da recorrência no mês (em qualquer
 *     status, inclusive REJEITADO), pula. O índice único parcial do banco garante isso até com
 *     dois processos ao mesmo tempo: a violação vira "pulado".
 *   - [Spec 09 RN-07] funcionário inativo ou desligado (desligado_em ≤ data) não gera.
 *   - [Spec 09 RN-10] data de geração antes do início (ex.: início dia 20, dia 5) → o primeiro
 *     mês é o seguinte.
 *   - Log sem valores nem nomes (CLAUDE.md, privacidade): só ids e competência.
 * VEJA TAMBÉM: app/Console/Commands/GerarRecorrencias.php, docs/specs/09-recorrencias.md.
 */
final class GerarRascunhosRecorrentes
{
    public function __construct(private readonly CriarRascunhoLancamento $criarRascunho) {}

    /**
     * @return array{gerados: int, pulados: int, meses_fechados: int}
     */
    public function executar(CarbonImmutable $hoje): array
    {
        $hoje = $hoje->startOfDay();
        $resultado = ['gerados' => 0, 'pulados' => 0, 'meses_fechados' => 0];

        $recorrencias = LancamentoRecorrente::query()
            ->with('funcionario')
            ->where('ativo', true)
            ->where('inicio', '<=', $hoje->toDateString())
            ->whereHas('funcionario', fn (Builder $q) => $q->where('ativo', true))
            ->orderBy('id')
            ->get();

        foreach ($recorrencias as $recorrencia) {
            foreach ($this->mesesDevidos($recorrencia, $hoje) as $data) {
                $chave = $this->gerarUm($recorrencia, $data);
                $resultado[$chave]++;
            }
        }

        return $resultado;
    }

    /**
     * Datas de geração já vencidas (≤ hoje) dentro da vigência da recorrência.
     *
     * @return list<CarbonImmutable>
     */
    private function mesesDevidos(LancamentoRecorrente $recorrencia, CarbonImmutable $hoje): array
    {
        $datas = [];
        $desligado = $recorrencia->funcionario->desligado_em;

        for ($mes = $recorrencia->inicio->startOfMonth(); $mes->lessThanOrEqualTo($hoje); $mes = $mes->addMonthNoOverflow()) {
            $data = $recorrencia->dataDeGeracao($mes);

            if ($data->lessThan($recorrencia->inicio) || $data->greaterThan($hoje)) {
                continue; // RN-10 (antes do início) e RN-03 (ainda não venceu).
            }
            if ($recorrencia->fim !== null && $data->greaterThan($recorrencia->fim)) {
                break;
            }
            if ($desligado !== null && $data->greaterThanOrEqualTo($desligado)) {
                break; // RN-07.
            }

            $datas[] = $data;
        }

        return $datas;
    }

    /** @return 'gerados'|'pulados'|'meses_fechados' */
    private function gerarUm(LancamentoRecorrente $recorrencia, CarbonImmutable $data): string
    {
        if ($this->jaGerado($recorrencia, $data)) {
            return 'pulados';
        }

        if (PeriodoFechado::estaFechado($data)) {
            Log::warning('recorrencias:gerar pulou mês fechado', [
                'recorrencia_id' => $recorrencia->id,
                'competencia' => $data->format('Y-m'),
            ]);

            return 'meses_fechados';
        }

        try {
            $this->criarRascunho->executar(
                new DadosLancamento(
                    tipoId: $recorrencia->tipo_id,
                    descricao: $recorrencia->descricao,
                    valor: $recorrencia->valor,
                    dataCompetencia: $data,
                    rateios: [new LinhaRateio($recorrencia->funcionario_id, '100.00')],
                    recorrenciaId: $recorrencia->id,
                ),
                OrigemLancamento::Recorrente,
                null,
            );
        } catch (UniqueConstraintViolationException) {
            // Outro processo gerou o mesmo mês no mesmo instante (RN-05): não é erro.
            return 'pulados';
        }

        return 'gerados';
    }

    private function jaGerado(LancamentoRecorrente $recorrencia, CarbonImmutable $data): bool
    {
        return Lancamento::query()
            ->where('recorrencia_id', $recorrencia->id)
            ->whereBetween('data_competencia', [$data->startOfMonth()->toDateString(), $data->endOfMonth()->toDateString()])
            ->exists();
    }
}
