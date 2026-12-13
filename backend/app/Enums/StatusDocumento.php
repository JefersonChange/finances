<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * O QUE É: os estados de um documento enviado (Spec 05 RN-07).
 * POR QUE EXISTE: a máquina de estados (App\Domain\Documentos\DocumentoStateMachine) só aceita
 *   estes valores, e o CHECK do banco também. Valores idênticos aos do front (types/documento.ts).
 * CONCEITOS:
 *   - Estados "do sistema" (Jobs): RECEBIDO → NORMALIZANDO → EXTRAINDO → AGUARDANDO_REVISAO | FALHA.
 *   - Estados "humanos": APROVADO e REJEITADO. [Invariante I1] Job nunca chega neles.
 */
enum StatusDocumento: string
{
    case Recebido = 'RECEBIDO';
    case Normalizando = 'NORMALIZANDO';
    case Extraindo = 'EXTRAINDO';
    case AguardandoRevisao = 'AGUARDANDO_REVISAO';
    case Aprovado = 'APROVADO';
    case Rejeitado = 'REJEITADO';
    case Falha = 'FALHA';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Estado em que nenhum Job vai mexer mais (o polling da fila pode parar). */
    public function final(): bool
    {
        return in_array($this, [self::AguardandoRevisao, self::Aprovado, self::Rejeitado, self::Falha], true);
    }

    /** Pode ser aberto na tela de revisão (Spec 08 RN-12: FALHA vira revisão manual). */
    public function revisavel(): bool
    {
        return in_array($this, [self::AguardandoRevisao, self::Falha], true);
    }
}
