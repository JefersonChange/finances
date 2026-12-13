<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PapelUsuario;
use App\Models\LancamentoRecorrente;
use App\Models\User;

/**
 * O QUE É: quem pode ver e mudar recorrências.
 * POR QUE EXISTE: [Spec 09 seção 3] [Q01.1] admin faz o cadastro; revisor vê (precisa saber de onde
 *   vêm os rascunhos que aprova em lote); consulta não vê.
 * QUEM USA: RecorrenciaController, SalvarRecorrenciaRequest (o Laravel acha a Policy pelo nome).
 * VEJA TAMBÉM: as Actions de app/Actions/Recorrencias conferem o papel de novo (defesa em
 *   profundidade: um Job ou comando não passa por aqui).
 */
final class LancamentoRecorrentePolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin, PapelUsuario::Revisor);
    }

    public function view(User $usuario, LancamentoRecorrente $recorrencia): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function update(User $usuario, LancamentoRecorrente $recorrencia): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    public function delete(User $usuario, LancamentoRecorrente $recorrencia): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }
}
