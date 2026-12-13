<?php

declare(strict_types=1);

/**
 * PROVA: [Spec 07 RN-14] o benchmark imprime uma linha por formato com as 3 taxas e o tempo, tem
 *   saída --json, não grava nada no banco e falha (exit 1) só com pasta/gabarito inválidos.
 * CONCEITOS: nos testes o modelo está desligado (OLLAMA_MODEL vazio): XML e PDF acertam pelas
 *   estratégias determinísticas; as imagens não têm quem as leia (acerto 0%).
 */

use App\Models\Documento;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

$pasta = __DIR__.'/../../fixtures/benchmark';

it('imprime a tabela por formato', function () use ($pasta): void {
    $this->artisan('extracao:benchmark', ['pasta' => $pasta])
        ->expectsOutputToContain('NFE_XML')
        ->expectsOutputToContain('100%')
        ->assertSuccessful();
});

it('--json: acerto por formato e nada fica no banco', function () use ($pasta): void {
    $usuarios = User::query()->count();

    Artisan::call('extracao:benchmark', ['pasta' => $pasta, '--json' => true]);
    $saida = json_decode(Artisan::output(), true);

    expect($saida['por_formato']['NFE_XML']['acerto'])->toBe(['valor_total' => 100, 'emitente_cnpj' => 100, 'data_emissao' => 100])
        ->and($saida['por_formato']['PDF']['acerto'])->toBe(['valor_total' => 100, 'emitente_cnpj' => 100, 'data_emissao' => 100])
        ->and($saida['por_formato']['IMAGEM']['documentos'])->toBe(2)
        ->and($saida['por_formato']['IMAGEM']['acerto']['valor_total'])->toBe(0)
        ->and($saida['documentos'])->toHaveCount(4)
        ->and(Documento::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe($usuarios);
});

it('--model sobrescreve o OLLAMA_MODEL só nesta execução', function () use ($pasta): void {
    Http::fake(['*' => Http::response(['error' => 'x'], 404)]);
    Artisan::call('extracao:benchmark', ['pasta' => $pasta, '--json' => true, '--model' => 'outro-modelo']);

    expect(json_decode(Artisan::output(), true)['modelo'])->toBe('outro-modelo');
});

it('pasta ou gabarito inválido → exit 1', function (): void {
    $this->artisan('extracao:benchmark', ['pasta' => '/nao/existe'])->assertFailed();
});
