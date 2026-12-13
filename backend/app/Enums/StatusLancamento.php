<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * O QUE É: os estados de um lançamento.
 * POR QUE EXISTE: [Spec 04 RN-03, ADR 1] separa proposta (RASCUNHO) de fato (APROVADO).
 *   Transições permitidas (e só estas, todas feitas por Actions):
 *     RASCUNHO → APROVADO   (AprovarLancamento, humano)
 *     RASCUNHO → REJEITADO  (RejeitarLancamento, humano; REJEITADO é final)
 *     APROVADO → RASCUNHO   (DesaprovarLancamento, só admin, só mês aberto)
 * QUEM USA: Lancamento (cast), Actions de lançamento, relatórios (só APROVADO).
 * VEJA TAMBÉM: docs/adr/0001-proposta-vs-fato.md, docs/specs/04-lancamentos-e-rateio.md.
 */
enum StatusLancamento: string
{
    case Rascunho = 'RASCUNHO';
    case Aprovado = 'APROVADO';
    case Rejeitado = 'REJEITADO';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
