<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\PapelUsuario;
use App\Enums\StatusLancamento;
use App\Exceptions\ConflitoException;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: devolve um lançamento APROVADO para RASCUNHO, para ser corrigido.
 * POR QUE EXISTE: [Spec 04 RN-17, Q04.3] num mês ainda ABERTO, nenhum relatório foi entregue,
 *   então corrigir direto é mais simples que um ajuste. Só o admin pode, com motivo.
 *   Em mês fechado: 409, e a correção é um AJUSTE (RN-14, Invariante I7).
 * QUEM USA: LancamentoController::desaprovar.
 * CONCEITOS:
 *   - O lançamento guarda só o ÚLTIMO ciclo (desaprovado_por/em/motivo). O histórico completo
 *     (aprovou, desaprovou, aprovou de novo...) fica na auditoria.
 *   - Lançamento vindo de documento (F3): só o lançamento volta; o documento continua aprovado.
 */
final class DesaprovarLancamento
{
    public function __construct(
        private readonly GarantirCompetenciaAberta $garantirCompetenciaAberta,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(Lancamento $lancamento, User $admin, string $motivo): Lancamento
    {
        if (! $admin->temPapel(PapelUsuario::Admin)) {
            throw new AuthorizationException('Só o admin desaprova lançamentos.');
        }

        $motivo = ValidarMotivo::validar($motivo);

        return DB::transaction(function () use ($lancamento, $admin, $motivo): Lancamento {
            $atual = Lancamento::query()->whereKey($lancamento->id)->lockForUpdate()->firstOrFail();

            if ($atual->status !== StatusLancamento::Aprovado) {
                throw new ConflitoException("Só lançamento aprovado pode ser desaprovado (status atual: {$atual->status->value}).");
            }

            $this->garantirCompetenciaAberta->executar(
                $atual->data_competencia,
                'Mês fechado: não dá para desaprovar. Use Ajustar.',
            );

            $aprovadoPorAntes = $atual->aprovado_por;

            $atual->status = StatusLancamento::Rascunho;
            $atual->aprovado_por = null;
            $atual->aprovado_em = null;
            $atual->desaprovado_por = $admin->id;
            $atual->desaprovado_em = now()->toImmutable();
            $atual->motivo_desaprovacao = $motivo;
            $atual->save();

            $this->auditoria->executar('lancamento.desaprovado', $atual, $admin, [
                'motivo' => $motivo,
                'aprovado_por_antes' => $aprovadoPorAntes,
            ]);

            return $atual;
        });
    }
}
