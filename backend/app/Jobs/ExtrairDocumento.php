<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Documentos\DocumentoStateMachine;
use App\Actions\Documentos\ExtrairDadosDocumento;
use App\Enums\StatusDocumento;
use App\Models\Documento;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * O QUE É: Job que roda a cascata de extração (fila `extracao`, 1 worker, 300 s, 2 tentativas).
 * POR QUE EXISTE: [Spec 06 seção 7] [CLAUDE.md] chamadas ao modelo local (F4) só acontecem dentro
 *   de Jobs nesta fila, nunca numa requisição HTTP. A fila separada impede que uma extração lenta
 *   no modelo atrase os outros Jobs (supervisor próprio no config/horizon.php).
 */
final class ExtrairDocumento implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(public readonly int $documentoId)
    {
        // [Decisão] Conexão própria (retry_after 330 s > timeout 300 s, config/queue.php). Nos
        // testes a fila é `sync` (phpunit.xml): o Job roda na hora, sem Redis.
        if (config('queue.default') !== 'sync') {
            $this->onConnection('redis-extracao');
        }
        $this->onQueue('extracao');
    }

    public function handle(ExtrairDadosDocumento $extrair): void
    {
        $documento = Documento::query()->find($this->documentoId);
        if ($documento !== null) {
            $extrair->executar($documento);
        }
    }

    public function failed(?Throwable $erro): void
    {
        $documento = Documento::query()->find($this->documentoId);
        if ($documento !== null && $documento->status === StatusDocumento::Extraindo) {
            app(DocumentoStateMachine::class)->peloSistema($documento, StatusDocumento::Falha, [
                'erro' => ['codigo' => 'TIMEOUT', 'mensagem' => 'A extração demorou demais ou falhou.'],
            ]);
        }
    }
}
