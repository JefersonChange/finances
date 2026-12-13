<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Documentos\DocumentoStateMachine;
use App\Actions\Documentos\NormalizarArquivoDocumento;
use App\Enums\StatusDocumento;
use App\Models\Documento;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * O QUE É: Job que normaliza o arquivo enviado (fila `default`, 3 tentativas).
 * POR QUE EXISTE: [Spec 05 RN-06] converter imagem/PDF demora; não pode travar a requisição de
 *   upload. A regra fica na Action (CLAUDE.md): o Job só chama.
 * CONCEITOS:
 *   - [Laravel] ShouldQueue + Queueable: o `dispatch()` grava o Job no Redis e um worker do
 *     Horizon executa depois. Recebe só o id (o documento é relido do banco na hora de rodar).
 *   - `failed()`: se as 3 tentativas falharem, o documento vai para FALHA (revisão manual).
 */
final class NormalizarDocumento implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    public function __construct(public readonly int $documentoId) {}

    public function handle(NormalizarArquivoDocumento $normalizar): void
    {
        $documento = Documento::query()->find($this->documentoId);
        if ($documento !== null) {
            $normalizar->executar($documento);
        }
    }

    public function failed(?Throwable $erro): void
    {
        $documento = Documento::query()->find($this->documentoId);
        if ($documento !== null && ! $documento->status->final()
            && DocumentoStateMachine::permitida($documento->status, StatusDocumento::Falha, false)) {
            app(DocumentoStateMachine::class)->peloSistema($documento, StatusDocumento::Falha, [
                'erro' => ['codigo' => 'ERRO_INTERNO', 'mensagem' => 'A normalização falhou depois de várias tentativas.'],
            ]);
        }
    }
}
