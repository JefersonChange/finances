<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PapelUsuario;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * O QUE É: fábrica de usuários FICTÍCIOS para testes.
 * POR QUE EXISTE: cada teste cria exatamente os usuários de que precisa, com o papel certo.
 * CONCEITOS:
 *   - [Laravel] Factory + states: `User::factory()->admin()->create()`.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'papel' => PapelUsuario::Consulta,
            'ativo' => true,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (): array => ['papel' => PapelUsuario::Admin]);
    }

    public function revisor(): static
    {
        return $this->state(fn (): array => ['papel' => PapelUsuario::Revisor]);
    }

    public function consulta(): static
    {
        return $this->state(fn (): array => ['papel' => PapelUsuario::Consulta]);
    }

    public function inativo(): static
    {
        return $this->state(fn (): array => ['ativo' => false]);
    }
}
