<?php

declare(strict_types=1);

/**
 * PROVA: [Spec 05 RN-07] [Invariante I1] a tabela de transições: o sistema (Jobs) nunca chega a
 *   APROVADO/REJEITADO; cada transição humana listada é permitida e qualquer outra é recusada.
 */

use App\Actions\Documentos\DocumentoStateMachine;
use App\Enums\StatusDocumento as S;

$permitidas = [
    'sistema' => [['RECEBIDO', 'NORMALIZANDO'], ['NORMALIZANDO', 'EXTRAINDO'], ['NORMALIZANDO', 'FALHA'], ['EXTRAINDO', 'AGUARDANDO_REVISAO'], ['EXTRAINDO', 'FALHA']],
    'humano' => [['AGUARDANDO_REVISAO', 'APROVADO'], ['AGUARDANDO_REVISAO', 'REJEITADO'], ['FALHA', 'APROVADO'], ['FALHA', 'REJEITADO'], ['FALHA', 'RECEBIDO'], ['REJEITADO', 'AGUARDANDO_REVISAO']],
];

it('aceita exatamente as transições da tabela e recusa todas as outras', function () use ($permitidas): void {
    foreach (['sistema' => false, 'humano' => true] as $porta => $humano) {
        foreach (S::cases() as $de) {
            foreach (S::cases() as $para) {
                $esperado = in_array([$de->value, $para->value], $permitidas[$porta], true);
                expect(DocumentoStateMachine::permitida($de, $para, $humano))
                    ->toBe($esperado, "{$porta}: {$de->value} → {$para->value}");
            }
        }
    }
});

it('I1: nenhuma transição do sistema termina em APROVADO ou REJEITADO', function (): void {
    foreach (S::cases() as $de) {
        expect(DocumentoStateMachine::permitida($de, S::Aprovado, false))->toBeFalse()
            ->and(DocumentoStateMachine::permitida($de, S::Rejeitado, false))->toBeFalse();
    }
});

it('RN-07: RECEBIDO → APROVADO é inválida até para um humano', function (): void {
    expect(DocumentoStateMachine::permitida(S::Recebido, S::Aprovado, true))->toBeFalse();
});
