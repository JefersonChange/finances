<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * O QUE É: tentativa de mudar o documento para um estado que a máquina de estados não permite.
 * POR QUE EXISTE: [Spec 05 RN-07] ex.: RECEBIDO → APROVADO. Na API vira 409 (o pedido conflita
 *   com o estado atual do documento).
 */
final class TransicaoInvalidaException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
