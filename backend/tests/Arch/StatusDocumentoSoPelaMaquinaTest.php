<?php

declare(strict_types=1);

/*
 * PROVA: [Spec 05 RN-07] o `status` de um documento só muda pela DocumentoStateMachine. Nenhum
 *   outro arquivo de app/ grava `status` de documento (atribuição no modelo ou UPDATE na tabela).
 */

it('nenhum arquivo fora da máquina de estados atribui status de documento', function (): void {
    $violacoes = [];
    $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../app'));
    foreach ($iterador as $arquivo) {
        if (! $arquivo instanceof SplFileInfo || $arquivo->getExtension() !== 'php'
            || $arquivo->getFilename() === 'DocumentoStateMachine.php') {
            continue;
        }
        $codigo = (string) file_get_contents($arquivo->getPathname());
        if (preg_match('/\$documento->status\s*=(?!=)|table\(\'documentos\'\)[^;]*\'status\'\s*=>|Documento::query\(\)[^;]*update\([^;]*\'status\'/s', $codigo) === 1) {
            $violacoes[] = $arquivo->getFilename();
        }
    }

    expect($violacoes)->toBe([]);
});
