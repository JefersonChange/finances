<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * O QUE É: o documento mudou desde que a pessoa abriu a revisão (lock otimista).
 * POR QUE EXISTE: [Spec 08 RN-04] dois revisores com a mesma tela aberta: quem salvar por último
 *   recebe 409 com a versão atual e quem alterou, e nada é sobrescrito.
 */
final class VersaoDesatualizadaException extends RuntimeException
{
    public function __construct(public readonly int $versionAtual, public readonly ?string $alteradoPor)
    {
        parent::__construct('Outro revisor alterou este documento. Recarregue para ver a versão atual.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'version_atual' => $this->versionAtual,
            'alterado_por' => $this->alteradoPor,
        ], 409);
    }
}
