<?php

declare(strict_types=1);

namespace App\Actions\Documentos;

use App\Enums\StatusDocumento;
use App\Exceptions\TransicaoInvalidaException;
use App\Jobs\NormalizarDocumento;
use App\Models\Documento;
use App\Models\User;

/**
 * O QUE É: "Reprocessar" um documento em FALHA: volta para RECEBIDO e roda tudo de novo.
 * POR QUE EXISTE: [Spec 05 RN-07] uma falha técnica passageira (worker caiu, dependência
 *   reinstalada) não deve obrigar a pessoa a preencher tudo à mão.
 * QUEM USA: DocumentoController::reprocessar.
 * CONCEITOS: DUPLICADO_CHAVE não é reprocessável (o resultado seria o mesmo).
 */
final class ReprocessarDocumento
{
    public function __construct(private readonly DocumentoStateMachine $maquina) {}

    public function executar(Documento $documento, User $ator): Documento
    {
        if ($documento->status !== StatusDocumento::Falha) {
            throw new TransicaoInvalidaException('Só documento em FALHA pode ser reprocessado.');
        }
        if (($documento->erro['codigo'] ?? null) === 'DUPLICADO_CHAVE') {
            throw new TransicaoInvalidaException('Esta nota já existe em outro documento; reprocessar não muda isso.');
        }

        $documento = $this->maquina->executar($documento, StatusDocumento::Recebido, $ator, $documento->version, ['erro' => null]);
        NormalizarDocumento::dispatch($documento->id);

        return $documento;
    }
}
