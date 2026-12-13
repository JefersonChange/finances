<?php

declare(strict_types=1);

/**
 * PROVA: [Spec 07 RN-04] o Job de extração vai para a conexão `redis-extracao` (retry_after 330 s,
 *   maior que o timeout de 300 s). Na conexão `redis` o retry_after é 90 s: um Job longo do modelo
 *   seria entregue de novo a outro worker no meio da execução.
 */

use App\Jobs\ExtrairDocumento;
use Illuminate\Support\Facades\Queue;

it('ExtrairDocumento usa a conexão redis-extracao e a fila extracao', function (): void {
    config(['queue.default' => 'redis']);
    Queue::fake();

    ExtrairDocumento::dispatch(123);

    Queue::assertPushed(ExtrairDocumento::class, fn (ExtrairDocumento $job): bool => $job->connection === 'redis-extracao' && $job->queue === 'extracao');
});

it('retry_after da conexão de extração é maior que o timeout do Job', function (): void {
    expect(config('queue.connections.redis-extracao.retry_after'))->toBeGreaterThan((new ExtrairDocumento(1))->timeout);
});
