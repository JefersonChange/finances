<?php

declare(strict_types=1);

namespace App\Actions\Funcionarios;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Exceptions\ConflitoException;
use App\Models\Funcionario;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: exclui um funcionário SEM vínculos.
 * POR QUE EXISTE: [Spec 02 RN-05] quem tem rateio não é excluído (o histórico perderia o dono);
 *   é desativado. A FK `rateios.funcionario_id ON DELETE RESTRICT` garante isso também no banco.
 *   A checagem de recorrências entra na F5 (Spec 09).
 * QUEM USA: FuncionarioController::destroy.
 */
final class ExcluirFuncionario
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Funcionario $funcionario, User $ator): void
    {
        DB::transaction(function () use ($funcionario, $ator): void {
            if ($funcionario->rateios()->exists()) {
                throw new ConflitoException('Este funcionário tem lançamentos. Desative-o em vez de excluir.');
            }

            $this->auditoria->executar('funcionario.excluido', $funcionario, $ator, [
                'antes' => $funcionario->dadosAuditaveis(),
            ]);

            $funcionario->delete();
        });
    }
}
