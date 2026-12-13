<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Exceptions\ConflitoException;
use App\Models\PeriodoFechado;
use Carbon\CarbonInterface;

/**
 * O QUE É: recusa (409) qualquer mudança cuja data de competência caia num mês fechado.
 * POR QUE EXISTE: [Invariante I7, Spec 04 RN-15] um relatório entregue não pode mudar depois.
 *   Correção de mês fechado vira AJUSTE no mês corrente (RN-14).
 *   Na F5, um trigger no banco reforça a mesma regra (Spec 10).
 * QUEM USA: CriarRascunhoLancamento, AtualizarRascunhoLancamento, AprovarLancamento, DesaprovarLancamento.
 */
final class GarantirCompetenciaAberta
{
    public function executar(
        CarbonInterface $competencia,
        string $mensagem = 'O mês de competência está fechado. Para corrigir, use Ajustar no lançamento original.',
    ): void {
        if (PeriodoFechado::estaFechado($competencia)) {
            throw new ConflitoException($mensagem);
        }
    }
}
