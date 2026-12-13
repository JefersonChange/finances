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
 * O QUE É: descarta uma proposta (RASCUNHO → REJEITADO), com motivo obrigatório.
 * POR QUE EXISTE: Spec 04 RN-03 e RN-05. REJEITADO é final: o registro fica para histórico,
 *   mas nunca entra em relatório.
 * QUEM USA: LancamentoController::rejeitar.
 */
final class RejeitarLancamento
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Lancamento $lancamento, User $ator, string $motivo): Lancamento
    {
        if (! $ator->temPapel(PapelUsuario::Admin, PapelUsuario::Revisor)) {
            throw new AuthorizationException('Só admin ou revisor rejeita lançamentos.');
        }

        $motivo = ValidarMotivo::validar($motivo);

        return DB::transaction(function () use ($lancamento, $ator, $motivo): Lancamento {
            $atual = Lancamento::query()->whereKey($lancamento->id)->lockForUpdate()->firstOrFail();

            if ($atual->status !== StatusLancamento::Rascunho) {
                throw new ConflitoException("Só rascunho pode ser rejeitado (status atual: {$atual->status->value}).");
            }

            $atual->status = StatusLancamento::Rejeitado;
            $atual->rejeitado_por = $ator->id;
            $atual->rejeitado_em = now()->toImmutable();
            $atual->motivo_rejeicao = $motivo;
            $atual->save();

            $this->auditoria->executar('lancamento.rejeitado', $atual, $ator, ['motivo' => $motivo]);

            return $atual;
        });
    }
}
