<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Funcionario;
use App\Support\Cpf;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * O QUE É: fábrica de funcionários FICTÍCIOS para testes.
 * POR QUE EXISTE: [CLAUDE.md] nunca usar CPF ou nome real em testes. O CPF é gerado aleatório
 *   com DV válido (Cpf::gerarFicticio) e o hash é calculado do mesmo jeito que a Action calcula.
 * CONCEITOS:
 *   - [Laravel] Factory: gera models com dados de exemplo; "states" (inativo(), desligado()) variam o padrão.
 *
 * @extends Factory<Funcionario>
 */
final class FuncionarioFactory extends Factory
{
    protected $model = Funcionario::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $cpf = Cpf::gerarFicticio();

        return [
            'nome' => fake()->firstName().' Exemplo',
            'cpf' => $cpf,
            'cpf_hash' => Cpf::hash($cpf),
            'cargo' => fake()->randomElement(['Vendedor', 'Analista', 'Atendente', 'Desenvolvedor']),
            'centro_custo' => fake()->randomElement([null, 'Comercial', 'Operações']),
            'ativo' => true,
            'admitido_em' => fake()->dateTimeBetween('-5 years', '-1 month')->format('Y-m-d'),
            'desligado_em' => null,
        ];
    }

    /** Com um CPF escolhido (ex.: para testar duplicidade). */
    public function comCpf(string $cpf): static
    {
        return $this->state(fn (): array => [
            'cpf' => Cpf::normalizar($cpf),
            'cpf_hash' => Cpf::hash($cpf),
        ]);
    }

    public function inativo(): static
    {
        return $this->state(fn (): array => ['ativo' => false]);
    }
}
