<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PapelUsuario;
use App\Models\Lancamento;
use App\Models\User;

/**
 * O QUE É: quem pode fazer o quê com lançamentos.
 * POR QUE EXISTE: matriz da Spec 01 (seção 3) e Spec 04 (seção 3):
 *   - todos leem (inclusive `consulta`, que vê salários: Q01.3);
 *   - admin e revisor criam/editam/excluem rascunho, aprovam, rejeitam e ajustam
 *     (inclusive o que a própria pessoa criou: Q01.5, auditado);
 *   - só admin desaprova (RN-17).
 *   A Policy decide QUEM pode. SE o estado permite (é rascunho? o mês está aberto?) é a Action
 *   que decide e devolve 409.
 * QUEM USA: LancamentoController.
 */
final class LancamentoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return true;
    }

    public function view(User $usuario, Lancamento $lancamento): bool
    {
        return true;
    }

    public function create(User $usuario): bool
    {
        return $this->operaLancamentos($usuario);
    }

    public function update(User $usuario, Lancamento $lancamento): bool
    {
        return $this->operaLancamentos($usuario);
    }

    public function delete(User $usuario, Lancamento $lancamento): bool
    {
        return $this->operaLancamentos($usuario);
    }

    public function aprovar(User $usuario, ?Lancamento $lancamento = null): bool
    {
        return $this->operaLancamentos($usuario);
    }

    public function rejeitar(User $usuario, Lancamento $lancamento): bool
    {
        return $this->operaLancamentos($usuario);
    }

    public function ajustar(User $usuario, Lancamento $lancamento): bool
    {
        return $this->operaLancamentos($usuario);
    }

    public function desaprovar(User $usuario, Lancamento $lancamento): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    private function operaLancamentos(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin, PapelUsuario::Revisor);
    }
}
