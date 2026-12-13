<?php

declare(strict_types=1);

namespace App\Actions\Revisao;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Exceptions\TransicaoInvalidaException;
use App\Models\Documento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: abre a revisão de um documento e grava a marca "fulano está revisando".
 * POR QUE EXISTE: [Spec 08 RN-01 a RN-03] avisa quem abre a mesma nota que outra pessoa já está
 *   nela. A marca vale 15 min e é renovada pelo batimento (RenovarRevisao).
 * QUEM USA: RevisaoDocumentoController::iniciar.
 * CONCEITOS:
 *   - A marca NÃO bloqueia: quem protege contra sobrescrita é o lock otimista (version). Por isso
 *     gravar a marca não incrementa a version (não é uma alteração dos dados da revisão).
 *   - Se outra pessoa está revisando, devolvemos quem é; o front pergunta e, se a pessoa decidir
 *     assumir, chama de novo com `assumir = true` (auditado).
 * VEJA TAMBÉM: RenovarRevisao, LiberarRevisao.
 */
final class IniciarRevisao
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /** @return array{documento: Documento, outro_revisor: array{nome: string, desde: string}|null} */
    public function executar(Documento $documento, User $usuario, bool $assumir = false): array
    {
        if (! $documento->status->revisavel()) {
            throw new TransicaoInvalidaException('Este documento não está disponível para revisão (status: '.$documento->status->value.').');
        }

        if ($documento->revisaoAtivaDeOutro($usuario)) {
            if (! $assumir) {
                return [
                    'documento' => $documento,
                    'outro_revisor' => [
                        'nome' => $documento->revisor->name ?? '—',
                        'desde' => $documento->revisando_desde?->toIso8601String() ?? '',
                    ],
                ];
            }
            $this->auditoria->executar('documento.revisao_assumida', $documento, $usuario, [
                'de' => $documento->revisando_por,
            ]);
        }

        DB::table('documentos')->where('id', $documento->id)->update([
            'revisando_por' => $usuario->id,
            'revisando_desde' => now(),
        ]);

        return ['documento' => $documento->refresh(), 'outro_revisor' => null];
    }
}
