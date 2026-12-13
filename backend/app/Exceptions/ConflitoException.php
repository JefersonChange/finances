<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * O QUE É: erro de "conflito com o estado atual" (HTTP 409).
 * POR QUE EXISTE: separa dois tipos de erro que o front trata de formas diferentes:
 *   - 422: o PEDIDO está errado (campo faltando, rateio somando 90). O usuário corrige o formulário.
 *   - 409: o pedido está certo, mas o ESTADO não permite (aprovar algo já aprovado, editar em mês
 *     fechado, excluir tipo em uso). O usuário precisa fazer outra coisa.
 * QUEM USA: Actions (lançam), Laravel (chama render() e devolve o JSON).
 * CONCEITOS:
 *   - [Laravel] Exceção "renderizável": se a exceção tem um método render(), o Laravel usa a
 *     resposta dele em vez da página de erro padrão.
 * VEJA TAMBÉM: docs/specs/04-lancamentos-e-rateio.md (seção 7, códigos de resposta).
 */
final class ConflitoException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
