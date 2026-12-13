<?php

declare(strict_types=1);

namespace App\Actions\TiposLancamento;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Exceptions\ConflitoException;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: exclui um tipo de lançamento SEM vínculos.
 * POR QUE EXISTE: [Spec 03 RN-04] tipo em uso é desativado, não excluído (a FK
 *   `lancamentos.tipo_id ON DELETE RESTRICT` garante isso também no banco).
 * QUEM USA: TipoLancamentoController::destroy.
 */
final class ExcluirTipoLancamento
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(TipoLancamento $tipo, User $ator): void
    {
        DB::transaction(function () use ($tipo, $ator): void {
            if ($tipo->lancamentos()->exists()) {
                throw new ConflitoException('Este tipo já tem lançamentos. Desative-o em vez de excluir.');
            }

            $this->auditoria->executar('tipo_lancamento.excluido', $tipo, $ator, [
                'antes' => $tipo->only(['nome', 'direcao', 'descricao', 'ativo']),
            ]);

            $tipo->delete();
        });
    }
}
