<?php

declare(strict_types=1);

/*
 * O QUE É: testes da view `partes_rateio` (valor em reais de cada funcionário).
 * PROVA: [Spec 04 RN-11] arredondamento a centavos, sobra para a maior parte (empate: menor id),
 *   e Σ partes = valor do lançamento, inclusive para ajuste negativo.
 */

use App\Enums\OrigemLancamento;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\ParteRateio;

/**
 * @param  list<string>  $percentuais
 * @return list<string> as partes, na ordem dos funcionários
 */
function partesDe(string $valor, array $percentuais, array $atributos = []): array
{
    $funcionarios = Funcionario::factory()->count(count($percentuais))->create()->sortBy('id')->values();
    $linhas = array_map(null, $funcionarios->all(), $percentuais);

    $lancamento = Lancamento::factory()->valor($valor)->comRateio($linhas)->create($atributos);

    return ParteRateio::query()
        ->where('lancamento_id', $lancamento->id)
        ->orderBy('funcionario_id')
        ->get()
        ->map(fn (ParteRateio $p): string => (string) $p->valor_parte->getAmount())
        ->all();
}

it('RN-11: divide e arredonda, com a sobra indo para a maior parte', function (string $valor, array $percentuais, array $esperado): void {
    $partes = partesDe($valor, $percentuais);

    expect($partes)->toBe($esperado);

    // Soma em centavos inteiros ("3.34" → 334), sem float, como manda a Invariante I5.
    $somaCentavos = array_sum(array_map(fn (string $p): int => (int) str_replace('.', '', $p), $partes));
    expect($somaCentavos)->toBe((int) str_replace('.', '', $valor));
})->with([
    'R$ 100 em 33.34/33.33/33.33' => ['100.00', ['33.34', '33.33', '33.33'], ['33.34', '33.33', '33.33']],
    'R$ 10 em 33.34/33.33/33.33 (sobra de 1 centavo)' => ['10.00', ['33.34', '33.33', '33.33'], ['3.34', '3.33', '3.33']],
    // 0.025 arredonda para 0.03 nas duas linhas (0.06 no total): a "sobra" é -0.01 e vai para a
    // maior parte; no empate, a do menor id.
    'R$ 0.05 em 50/50 (sobra negativa, empate: menor id)' => ['0.05', ['50.00', '50.00'], ['0.02', '0.03']],
    'R$ 1.000 em 70/30' => ['1000.00', ['70.00', '30.00'], ['700.00', '300.00']],
    'R$ 100 inteiro' => ['100.00', ['100.00'], ['100.00']],
]);

it('RN-11: funciona com ajuste negativo (soma das partes = valor)', function (): void {
    $original = Lancamento::factory()->aprovado()->rateioInteiro()->create();

    $partes = partesDe('-10.00', ['33.34', '33.33', '33.33'], [
        'origem' => OrigemLancamento::Ajuste,
        'ajusta_lancamento_id' => $original->id,
    ]);

    expect($partes)->toBe(['-3.34', '-3.33', '-3.33']);
});
