<?php

declare(strict_types=1);

namespace App\Actions\Revisao;

use App\Actions\Documentos\DocumentoStateMachine;
use App\Exceptions\TransicaoInvalidaException;
use App\Models\Documento;
use App\Models\User;

/**
 * O QUE É: "Salvar rascunho" da revisão: guarda o formulário em `extracao.revisao`.
 * POR QUE EXISTE: [Spec 08 RN-09] a pessoa pode parar e continuar depois. Não cria lançamento e não
 *   muda o status, mas é uma escrita concorrente: confere e incrementa a `version` (RN-04).
 */
final class SalvarRevisao
{
    public function __construct(private readonly DocumentoStateMachine $maquina) {}

    /** @param  array<string, mixed>  $dados */
    public function executar(Documento $documento, User $usuario, int $version, array $dados): Documento
    {
        if (! $documento->status->revisavel()) {
            throw new TransicaoInvalidaException('Este documento não está mais em revisão.');
        }

        $extracao = $documento->extracao ?? [];
        $extracao['revisao'] = ['salvo_por' => $usuario->id, 'salvo_em' => now()->toIso8601String(), 'dados' => $dados];

        return $this->maquina->salvarComVersao($documento, $version, [
            'extracao' => $extracao,
            'revisando_por' => $usuario->id,
            'revisando_desde' => now(),
        ]);
    }
}
