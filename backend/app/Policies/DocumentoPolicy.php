<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PapelUsuario;
use App\Models\Documento;
use App\Models\User;

/**
 * O QUE É: quem pode fazer o quê com documentos (Spec 05 seção 3, Spec 08 seção 3).
 * POR QUE EXISTE: [Q05.4] `consulta` vê a fila (status), mas NÃO abre os arquivos nem a revisão:
 *   comprovantes podem ter dados pessoais. Reabrir rejeitado é só admin (Spec 05 RN-11).
 *   Excluir o anexo é admin ou revisor (Spec 05 RN-17); a Action exige o vínculo com gasto ou retorno.
 */
final class DocumentoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return true;
    }

    public function view(User $usuario, Documento $documento): bool
    {
        return true;
    }

    public function create(User $usuario): bool
    {
        return $this->opera($usuario);
    }

    /** Ver o arquivo e as páginas (URL assinada). */
    public function verArquivo(User $usuario, Documento $documento): bool
    {
        return $this->opera($usuario);
    }

    public function revisar(User $usuario, Documento $documento): bool
    {
        return $this->opera($usuario);
    }

    public function reprocessar(User $usuario, Documento $documento): bool
    {
        return $this->opera($usuario);
    }

    public function reabrir(User $usuario, Documento $documento): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin);
    }

    /** [Spec 05 RN-17] Quem opera lançamentos pode pedir a exclusão; o vínculo é a Action. */
    public function delete(User $usuario, Documento $documento): bool
    {
        return $this->opera($usuario);
    }

    private function opera(User $usuario): bool
    {
        return $usuario->temPapel(PapelUsuario::Admin, PapelUsuario::Revisor);
    }
}
