<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Funcionario;
use App\Models\LancamentoRecorrente;
use App\Models\TipoLancamento;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * O QUE É: fábrica de recorrências para testes e seed (Spec 09).
 * CONCEITOS: valores fictícios; o funcionário vem da FuncionarioFactory (CPF fictício com DV válido).
 *
 * @extends Factory<LancamentoRecorrente>
 */
final class LancamentoRecorrenteFactory extends Factory
{
    protected $model = LancamentoRecorrente::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'funcionario_id' => Funcionario::factory(),
            'tipo_id' => TipoLancamento::factory()->custo(),
            'descricao' => 'Salário mensal',
            'valor' => Dinheiro::de('3000.00'),
            'dia_do_mes' => 5,
            'inicio' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'fim' => null,
            'ativo' => true,
        ];
    }

    /** Valor em texto ("1234.56"), convertido para Money (I5). */
    public function valor(string $valor): static
    {
        return $this->state(fn (): array => ['valor' => Dinheiro::de($valor)]);
    }

    public function dia(int $dia): static
    {
        return $this->state(fn (): array => ['dia_do_mes' => $dia]);
    }

    public function desde(string $inicio, ?string $fim = null): static
    {
        return $this->state(fn (): array => ['inicio' => $inicio, 'fim' => $fim]);
    }

    public function inativa(): static
    {
        return $this->state(fn (): array => ['ativo' => false]);
    }
}
