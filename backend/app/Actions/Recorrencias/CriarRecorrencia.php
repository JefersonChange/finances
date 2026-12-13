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
 * O QUE É: cadastra uma recorrência.
 * POR QUE EXISTE: [Spec 09 RN-01] [Q01.1] só admin cadastra; a descrição padrão é o nome do tipo.
 * QUEM USA: RecorrenciaController::store.
 * VEJA TAMBÉM: GerarRascunhosRecorrentes.php (quem usa a recorrência depois).
 */
final class CriarRecorrencia
{
    public function __construct(
        private readonly ValidarRecorrencia $validar,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(DadosRecorrencia $dados, User $usuario): LancamentoRecorrente
    {
        if (! $usuario->temPapel(PapelUsuario::Admin)) {
            throw new AuthorizationException('Só admin cadastra recorrências.');
        }

        $this->validar->executar($dados);

        return DB::transaction(function () use ($dados, $usuario): LancamentoRecorrente {
            $recorrencia = new LancamentoRecorrente(LancamentoRecorrente::atributosDe($dados));
            $recorrencia->criado_por = $usuario->id;
            $recorrencia->save();

            $this->auditoria->executar('recorrencia.criada', $recorrencia, $usuario, [
                'depois' => $recorrencia->dadosAuditaveis(),
            ]);

            return $recorrencia;
        });
    }
}
