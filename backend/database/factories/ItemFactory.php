<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * O QUE É: gera itens fictícios para testes e seed.
 * POR QUE EXISTE: testes precisam de itens prontos. Nomes de coisas, nunca de pessoas reais
 *   (CLAUDE.md, privacidade).
 * QUEM USA: testes (Pest), DatabaseSeeder.
 *
 * @extends Factory<Item>
 */
final class ItemFactory extends Factory
{
    protected $model = Item::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        /** @var string $base */
        $base = fake()->randomElement([
            'Cartão de crédito', 'Curso de inglês', 'Carro', 'Academia', 'Plano de saúde',
            'Aluguel do apartamento', 'Notebook de trabalho', 'Contrato de manutenção',
        ]);
        // O número no fim mantém o nome único (Spec 02 RN-02) mesmo com muitos itens no teste.
        $nome = $base.' '.fake()->unique()->numberBetween(1, 999999);

        return [
            'nome' => $nome,
            'nome_normalizado' => Item::normalizarNome($nome),
            'descricao' => null,
            'ativo' => true,
        ];
    }

    public function inativo(): self
    {
        return $this->state(['ativo' => false]);
    }
}
