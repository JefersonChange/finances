<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * O QUE É: o arquivo enviado já existe (mesmo SHA-256).
 * POR QUE EXISTE: [Invariante I6] [Spec 05 RN-03] a resposta 409 traz o id do original, para a
 *   tela de envio mostrar o link "ver o documento já enviado".
 */
final class DocumentoDuplicadoException extends RuntimeException
{
    public function __construct(public readonly int $documentoId)
    {
        parent::__construct('Este arquivo já foi enviado.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'documento_id' => $this->documentoId], 409);
    }
}
