<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Grupo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * O QUE É: gera grupos fictícios para testes.
 * POR QUE EXISTE: os testes de item e de cor precisam de um grupo pronto, com nome único e
 *   cor hexadecimal válida (Spec 16 RN-04).
 * QUEM USA: testes (Pest).
 *
 * @extends Factory<Grupo>
 */
final class GrupoFactory extends Factory
{
    protected $model = Grupo::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $nome = 'Grupo '.fake()->unique()->numberBetween(1, 999999);
        /** @var string $cor */
        $cor = fake()->randomElement(['#1D4ED8', '#047857', '#C2410C', '#6D28D9']);

        return [
            'nome' => $nome,
            'nome_normalizado' => Grupo::normalizarNome($nome),
            'cor' => $cor,
        ];
    }
}
