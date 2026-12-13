<?php

declare(strict_types=1);

/*
 * O QUE É: configuração do modelo local (Ollama) usado pela última estratégia da cascata.
 * POR QUE EXISTE: [Spec 07 RN-01] tudo vem do .env, para trocar de modelo ou ajustar a CPU sem
 *   mexer no código. Trocar OLLAMA_MODEL exige rodar `php artisan extracao:benchmark` antes e
 *   depois (CLAUDE.md, Spec 07 RN-15).
 * CONCEITOS:
 *   - OLLAMA_MODEL vazio = modelo desligado: o LocalVisionExtractor diz que não suporta nada e a
 *     foto vai para revisão manual (os testes usam isso, phpunit.xml).
 *   - num_thread: núcleos que o Ollama usa. Deixe 2 livres para a API e o Postgres.
 * VEJA TAMBÉM: docs/adr/0002-modelo-local-cpu.md, app/Extracao/Ollama/OllamaClient.php.
 */

return [
    'ollama' => [
        'url' => env('OLLAMA_URL', 'http://ollama:11434'),
        'modelo' => env('OLLAMA_MODEL', 'glm-ocr'),
        // Segundos de espera por uma resposta. Menor que o timeout do Job (300 s).
        'timeout' => (int) env('OLLAMA_TIMEOUT', 240),
        // Quanto tempo o modelo fica carregado na memória depois da última chamada.
        'keep_alive' => env('OLLAMA_KEEP_ALIVE', '10m'),
        'num_thread' => (int) env('OLLAMA_NUM_THREAD', max(1, (int) (shell_exec('nproc 2>/dev/null') ?: 4) - 2)),
    ],

    // [Spec 07 RN-06 / Q07.3] Páginas enviadas ao modelo por documento; o resto fica para revisão manual.
    'paginas_por_documento' => 5,

    // [Spec 07 RN-03] Novas tentativas quando a resposta não passa na validação (além da primeira).
    'tentativas_extras' => 2,
];
