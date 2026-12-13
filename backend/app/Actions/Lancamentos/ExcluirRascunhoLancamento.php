<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\StatusLancamento;
use App\Exceptions\ConflitoException;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: exclui um lançamento que ainda é RASCUNHO.
 * POR QUE EXISTE: [Spec 04 RN-06] aprovado não é excluído (sumiria de relatórios); rejeitado
 *   também não (é histórico). As linhas de rateio vão junto (FK ON DELETE CASCADE).
 * QUEM USA: LancamentoController::destroy.
 */
final class ExcluirRascunhoLancamento
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Lancamento $lancamento, User $ator): void
    {
        DB::transaction(function () use ($lancamento, $ator): void {
            $atual = Lancamento::query()->whereKey($lancamento->id)->lockForUpdate()->firstOrFail();

            if ($atual->status !== StatusLancamento::Rascunho) {
                throw new ConflitoException('Só rascunho pode ser excluído.');
            }

            $this->auditoria->executar('lancamento.excluido', $atual, $ator, [
                'antes' => $atual->dadosAuditaveis(),
            ]);

            $atual->delete();
        });
    }
}
