<?php

declare(strict_types=1);

namespace App\Actions\Periodos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\PapelUsuario;
use App\Exceptions\ConflitoException;
use App\Exceptions\PendenciasFechamentoException;
use App\Models\PeriodoFechado;
use App\Models\User;
use App\Reports\SnapshotPeriodo;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: fecha um mês: confere as regras, calcula o snapshot, grava o hash e, a partir daí, o
 *   trigger do banco recusa qualquer mudança em lançamentos daquele mês.
 * POR QUE EXISTE: [Spec 10 RN-12, RN-13] [Invariante I7] [ADR 7] o relatório de um mês fechado
 *   nunca mais muda. Correção vira AJUSTE no mês corrente.
 * QUEM USA: PeriodoFechadoController::store. Nenhuma tool MCP fecha mês (CLAUDE.md).
 * CONCEITOS:
 *   - Ordem das checagens: papel (403) → mês corrente/futuro (422) → já fechado (409) →
 *     pendências (409 com a lista).
 *   - `LOCK TABLE lancamentos, rateios IN SHARE MODE`: durante o fechamento ninguém grava
 *     lançamento (quem tentar espera alguns milissegundos). Sem isso, uma aprovação que
 *     começasse junto poderia entrar no mês DEPOIS do snapshot calculado e ANTES do registro
 *     gravado, e o hash não bateria mais. Fechar mês é raro; a espera curta é um preço baixo.
 *   - Fechar um mês sem lançamentos é permitido (snapshot com listas vazias, Spec 10 seção 9).
 * VEJA TAMBÉM: app/Reports/SnapshotPeriodo.php, database/migrations/*_create_trigger_bloquear_mes_fechado.php.
 */
final class FecharPeriodo
{
    public function __construct(
        private readonly SnapshotPeriodo $snapshot,
        private readonly ListarPendenciasDoMes $pendencias,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(CarbonImmutable $competencia, User $usuario): PeriodoFechado
    {
        if (! $usuario->temPapel(PapelUsuario::Admin)) {
            throw new AuthorizationException('Só admin fecha mês.');
        }

        $mes = $competencia->startOfMonth();

        // [Q10.3] O mês corrente e os futuros ainda podem receber lançamentos: não fecham.
        if ($mes->greaterThanOrEqualTo(CarbonImmutable::now()->startOfMonth())) {
            throw ValidationException::withMessages([
                'competencia' => 'Só é possível fechar meses que já terminaram.',
            ]);
        }

        return DB::transaction(function () use ($mes, $usuario): PeriodoFechado {
            DB::statement('LOCK TABLE lancamentos, rateios IN SHARE MODE');

            // [Q10.2] Mês fechado não reabre e não fecha de novo.
            if (PeriodoFechado::query()->whereKey($mes->toDateString())->lockForUpdate()->exists()) {
                throw new ConflitoException('Este mês já está fechado.');
            }

            $pendencias = $this->pendencias->executar($mes);
            if ($pendencias['rascunhos'] !== [] || $pendencias['documentos'] !== []) {
                throw new PendenciasFechamentoException($pendencias);
            }

            $snapshot = $this->snapshot->calcular($mes);

            $periodo = new PeriodoFechado;
            $periodo->competencia = $mes;
            $periodo->fechado_por = $usuario->id;
            $periodo->fechado_em = CarbonImmutable::now();
            $periodo->snapshot = $snapshot;
            $periodo->snapshot_hash = SnapshotPeriodo::hash($snapshot);
            $periodo->save();

            // Sem "alvo": a chave do período é uma data e a coluna subject_id da auditoria é
            // numérica. A competência vai nas propriedades.
            $this->auditoria->executar('periodo.fechado', null, $usuario, [
                'competencia' => $mes->format('Y-m'),
                'snapshot_hash' => $periodo->snapshot_hash,
                'lancamentos' => is_array($snapshot['lancamentos'] ?? null) ? count($snapshot['lancamentos']) : 0,
            ]);

            return $periodo;
        });
    }
}
