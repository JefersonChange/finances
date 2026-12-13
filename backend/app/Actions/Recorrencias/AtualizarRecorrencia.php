<?php

declare(strict_types=1);

namespace App\Actions\Recorrencias;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosRecorrencia;
use App\Enums\PapelUsuario;
use App\Models\LancamentoRecorrente;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: edita uma recorrência (inclusive desativar).
 * POR QUE EXISTE: [Spec 09 RN-06] a mudança vale só para gerações FUTURAS: rascunhos já gerados
 *   têm o valor copiado e não são tocados aqui.
 * QUEM USA: RecorrenciaController::update.
 */
final class AtualizarRecorrencia
{
    public function __construct(
        private readonly ValidarRecorrencia $validar,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(LancamentoRecorrente $recorrencia, DadosRecorrencia $dados, User $usuario): LancamentoRecorrente
    {
        if (! $usuario->temPapel(PapelUsuario::Admin)) {
            throw new AuthorizationException('Só admin edita recorrências.');
        }

        // Desativar uma recorrência de funcionário já inativo precisa funcionar: só valida
        // funcionário/tipo ativos quando a recorrência continua (ou volta a ser) ativa.
        if ($dados->ativo) {
            $this->validar->executar($dados);
        }

        return DB::transaction(function () use ($recorrencia, $dados, $usuario): LancamentoRecorrente {
            $antes = $recorrencia->dadosAuditaveis();
            $recorrencia->fill(LancamentoRecorrente::atributosDe($dados))->save();

            $this->auditoria->executar('recorrencia.atualizada', $recorrencia, $usuario, [
                'antes' => $antes,
                'depois' => $recorrencia->dadosAuditaveis(),
            ]);

            return $recorrencia;
        });
    }
}
