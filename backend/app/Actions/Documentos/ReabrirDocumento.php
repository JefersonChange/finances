<?php

declare(strict_types=1);

namespace App\Actions\Documentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Actions\Lancamentos\ValidarMotivo;
use App\Enums\StatusDocumento;
use App\Models\Documento;
use App\Models\User;

/**
 * O QUE É: o admin reabre um documento REJEITADO por engano (volta para AGUARDANDO_REVISAO).
 * POR QUE EXISTE: [Spec 05 RN-11] como o mesmo arquivo nunca entra duas vezes (I6), sem isto uma
 *   rejeição errada não teria conserto. Exige motivo, é auditado e limpa o motivo da rejeição.
 * QUEM USA: DocumentoController::reabrir.
 */
final class ReabrirDocumento
{
    public function __construct(
        private readonly DocumentoStateMachine $maquina,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(Documento $documento, User $admin, string $motivo): Documento
    {
        ValidarMotivo::validar($motivo);

        $documento = $this->maquina->executar($documento, StatusDocumento::AguardandoRevisao, $admin, $documento->version, [
            'motivo_rejeicao' => null,
        ]);
        $this->auditoria->executar('documento.reaberto', $documento, $admin, ['motivo' => $motivo]);

        return $documento;
    }
}
