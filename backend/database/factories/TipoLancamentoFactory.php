<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DirecaoLancamento;
use App\Models\TipoLancamento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * O QUE É: fábrica de tipos de lançamento fictícios para testes.
 *
 * @extends Factory<TipoLancamento>
 */
final class TipoLancamentoFactory extends Factory
{
    protected $model = TipoLancamento::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        // Sufixo único: dois tipos de teste nunca colidem no UNIQUE(nome_normalizado, direcao).
        $nome = 'Tipo '.fake()->unique()->numerify('####');

        return [
            'nome' => $nome,
            'nome_normalizado' => TipoLancamento::normalizarNome($nome),
            'direcao' => DirecaoLancamento::Custo,
            'descricao' => null,
            'ativo' => true,
        ];
    }

    public function custo(): static
    {
        return $this->state(fn (): array => ['direcao' => DirecaoLancamento::Custo]);
    }

    public function retorno(): static
    {
        return $this->state(fn (): array => ['direcao' => DirecaoLancamento::Retorno]);
    }

    public function inativo(): static
    {
        return $this->state(fn (): array => ['ativo' => false]);
    }

    public function chamado(string $nome): static
    {
        return $this->state(fn (): array => [
            'nome' => $nome,
            'nome_normalizado' => TipoLancamento::normalizarNome($nome),
        ]);
    }
}
