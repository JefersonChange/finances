<?php

declare(strict_types=1);

namespace App\Actions\Recorrencias;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\PapelUsuario;
use App\Exceptions\ConflitoException;
use App\Models\LancamentoRecorrente;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: apaga uma recorrência que nunca gerou lançamento.
 * POR QUE EXISTE: [Spec 09 seção 7] com lançamentos gerados, apagar perderia a origem deles
 *   (a chave estrangeira também impede): 409, "desative em vez de excluir".
 * QUEM USA: RecorrenciaController::destroy.
 */
final class ExcluirRecorrencia
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(LancamentoRecorrente $recorrencia, User $usuario): void
    {
        if (! $usuario->temPapel(PapelUsuario::Admin)) {
            throw new AuthorizationException('Só admin exclui recorrências.');
        }

        if ($recorrencia->lancamentos()->exists()) {
            throw new ConflitoException('Esta recorrência já gerou lançamentos: desative em vez de excluir.');
        }

        DB::transaction(function () use ($recorrencia, $usuario): void {
            $this->auditoria->executar('recorrencia.excluida', $recorrencia, $usuario, [
                'antes' => $recorrencia->dadosAuditaveis(),
            ]);
            $recorrencia->delete();
        });
    }
}
