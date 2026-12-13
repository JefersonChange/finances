<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use Illuminate\Validation\ValidationException;

/**
 * O QUE É: confere o motivo de uma rejeição ou desaprovação (3 a 500 caracteres).
 * POR QUE EXISTE: Spec 04 RN-05 e RN-17. O FormRequest já confere no HTTP; esta checagem cobre
 *   quem chama a Action por outra porta.
 * QUEM USA: RejeitarLancamento, DesaprovarLancamento.
 */
final class ValidarMotivo
{
    public const MINIMO = 3;

    public const MAXIMO = 500;

    /** Devolve o motivo sem espaços nas pontas, ou lança 422. */
    public static function validar(string $motivo): string
    {
        $motivo = trim($motivo);
        $tamanho = mb_strlen($motivo);

        if ($tamanho < self::MINIMO || $tamanho > self::MAXIMO) {
            throw ValidationException::withMessages([
                'motivo' => 'Explique o motivo em '.self::MINIMO.' a '.self::MAXIMO.' caracteres.',
            ]);
        }

        return $motivo;
    }

    public function executar(string $motivo): string
    {
        return self::validar($motivo);
    }
}
