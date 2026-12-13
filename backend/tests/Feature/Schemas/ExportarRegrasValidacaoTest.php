<?php

declare(strict_types=1);

/**
 * PROVA: [Spec 13 RN-08] o JSON de regras versionado no front está igual às regras atuais dos
 *   FormRequests. Se alguém mudar um FormRequest e não rodar `php artisan schemas:exportar`, este
 *   teste quebra; e o teste do front (espelhoBackend.spec.ts) quebra se o Zod não acompanhar.
 */

use App\Console\Commands\ExportarRegrasValidacao;

it('o regras-backend.json do front está atualizado', function (): void {
    $caminho = base_path('../frontend/src/schemas/regras-backend.json');

    if (! is_file($caminho)) {
        // No container do backend o front pode não estar montado; o CI monta os dois.
        $this->markTestSkipped('frontend/ não está acessível a partir do backend.');
    }

    // Compara o conteúdo (não o texto): a indentação do arquivo não importa, só as regras.
    expect(json_decode((string) file_get_contents($caminho), true))
        ->toBe(json_decode(ExportarRegrasValidacao::gerarJson(), true));
});

it('o comando grava o arquivo no caminho pedido', function (): void {
    $saida = sys_get_temp_dir().'/regras-'.uniqid().'.json';

    $this->artisan('schemas:exportar', ['--saida' => $saida])->assertSuccessful();

    expect(json_decode((string) file_get_contents($saida), true))
        ->toHaveKeys(['funcionario', 'tipoLancamento', 'lancamento', 'motivo']);
    unlink($saida);
});
