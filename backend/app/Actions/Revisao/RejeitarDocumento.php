<?php

declare(strict_types=1);

namespace App\Actions\Revisao;

use App\Actions\Documentos\DocumentoStateMachine;
use App\Actions\Lancamentos\ValidarMotivo;
use App\Enums\StatusDocumento;
use App\Models\Documento;
use App\Models\User;

/**
 * O QUE É: rejeitar um documento na revisão (ex.: nota de outra empresa, foto ilegível).
 * POR QUE EXISTE: [Spec 08 RN-11] exige motivo; nenhum lançamento é criado.
 */
final class RejeitarDocumento
{
    public function __construct(private readonly DocumentoStateMachine $maquina) {}

    public function executar(Documento $documento, User $usuario, int $version, string $motivo): Documento
    {
        $motivo = ValidarMotivo::validar($motivo);

        return $this->maquina->executar($documento, StatusDocumento::Rejeitado, $usuario, $version, [
            'motivo_rejeicao' => $motivo,
            'revisando_por' => null,
            'revisando_desde' => null,
        ]);
    }
}
