<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * O QUE É: por qual porta o lançamento entrou no sistema.
 * POR QUE EXISTE: [Spec 04 RN-02] a origem é definida pela Action que cria, NUNCA pelo cliente.
 *   Ela também decide uma regra: só AJUSTE pode ter valor negativo (RN-14).
 * QUEM USA: Lancamento (cast), CriarRascunhoLancamento, filtros da lista.
 * VEJA TAMBÉM: docs/specs/04-lancamentos-e-rateio.md.
 */
enum OrigemLancamento: string
{
    /** Digitado no formulário da SPA. */
    case Form = 'FORM';
    /** Proposto pela extração de um documento (F3). */
    case Documento = 'DOCUMENTO';
    /** Criado por um cliente MCP (F6). */
    case Mcp = 'MCP';
    /** Gerado por uma recorrência mensal (F5). */
    case Recorrente = 'RECORRENTE';
    /** Correção de um lançamento de mês fechado (Spec 04 RN-14). */
    case Ajuste = 'AJUSTE';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
