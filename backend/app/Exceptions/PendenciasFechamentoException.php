<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * O QUE É: erro 409 do fechamento de mês quando ainda há rascunhos ou documentos pendentes.
 * POR QUE EXISTE: [Spec 10 RN-12, Q10.1] o mês não fecha com pendências, e a tela precisa da LISTA
 *   delas (o modal de confirmação mostra o que falta resolver), não só de uma mensagem.
 * QUEM USA: FecharPeriodo (lança); o Laravel chama render() e devolve o JSON.
 * VEJA TAMBÉM: app/Actions/Periodos/FecharPeriodo.php.
 */
final class PendenciasFechamentoException extends RuntimeException
{
    /**
     * @param  array{rascunhos: list<array<string, mixed>>, documentos: list<array<string, mixed>>}  $pendencias
     */
    public function __construct(public readonly array $pendencias)
    {
        parent::__construct('O mês tem pendências: aprove, rejeite ou exclua os rascunhos e resolva os documentos antes de fechar.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'pendencias' => $this->pendencias], 409);
    }
}
