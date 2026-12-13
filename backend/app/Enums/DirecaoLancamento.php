<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * O QUE É: as duas direções de um tipo de lançamento.
 * POR QUE EXISTE: [Spec 03 RN-01] CUSTO é dinheiro investido no funcionário; RETORNO é dinheiro
 *   que ele trouxe. O ROI (Spec 10) é (RETORNO − CUSTO) ÷ CUSTO, então a direção errada inverte o sinal.
 * QUEM USA: TipoLancamento (cast), FormRequests de tipo, filtros de lançamento.
 * CONCEITOS:
 *   - [Laravel] Backed enum (PHP 8.1+): cada caso tem um valor string gravado no banco.
 * VEJA TAMBÉM: docs/specs/03-tipos-de-lancamento.md.
 */
enum DirecaoLancamento: string
{
    case Custo = 'CUSTO';
    case Retorno = 'RETORNO';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
