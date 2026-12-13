<?php

declare(strict_types=1);

/*
 * O QUE É: teste de arquitetura que proíbe `float` no código que lida com dinheiro.
 * PROVA: [Invariante I5, Spec 14 RN-10] nenhum tipo `float`, cast `(float)` ou `floatval()` em
 *   app/Actions, app/Reports, app/Data, app/Models, app/Casts, app/Support e app/Extracao.
 * CONCEITOS:
 *   - O Pest `arch()` não enxerga tipos de parâmetro, então o teste lê o código com o tokenizador
 *     do PHP (token_get_all). Comentários e textos entre aspas são tokens separados, então a
 *     palavra "float" num comentário (como este) não conta.
 */

/** @return list<string> */
function arquivosDeDinheiro(): array
{
    $pastas = ['Actions', 'Reports', 'Data', 'Models', 'Casts', 'Support', 'Extracao'];
    $arquivos = [];

    foreach ($pastas as $pasta) {
        $caminho = __DIR__."/../../app/{$pasta}";
        if (! is_dir($caminho)) {
            continue;
        }

        $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($caminho));
        foreach ($iterador as $arquivo) {
            if ($arquivo instanceof SplFileInfo && $arquivo->getExtension() === 'php') {
                $arquivos[] = $arquivo->getPathname();
            }
        }
    }

    return $arquivos;
}

/** @return list<string> descrições dos usos de float encontrados no código */
function usosDeFloat(string $codigo): array
{
    $usos = [];

    foreach (token_get_all($codigo) as $token) {
        if (! is_array($token)) {
            continue;
        }

        [$id, $texto, $linha] = $token;

        if ($id === T_DOUBLE_CAST) {
            $usos[] = "cast {$texto} na linha {$linha}";
        } elseif ($id === T_STRING && in_array(strtolower($texto), ['float', 'floatval', 'double'], true)) {
            $usos[] = "{$texto} na linha {$linha}";
        }
    }

    return $usos;
}

it('I5: nenhum float no código de dinheiro', function (): void {
    $violacoes = [];

    foreach (arquivosDeDinheiro() as $arquivo) {
        foreach (usosDeFloat((string) file_get_contents($arquivo)) as $uso) {
            $violacoes[] = basename($arquivo).": {$uso}";
        }
    }

    expect($violacoes)->toBe([]);
});

it('RN-10: o detector pega uma propriedade `float $valor` numa Action', function (): void {
    $codigo = '<?php final class Exemplo { public function executar(float $valor): void {} }';

    expect(usosDeFloat($codigo))->not->toBe([]);
});

it('RN-10: a palavra float em comentário ou texto não conta', function (): void {
    $codigo = '<?php /* nunca use float */ $x = "float";';

    expect(usosDeFloat($codigo))->toBe([]);
});
