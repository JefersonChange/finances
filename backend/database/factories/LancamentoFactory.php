<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrigemLancamento;
use App\Enums\StatusLancamento;
use App\Models\Item;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * O QUE É: fábrica de lançamentos fictícios para TESTES.
 * POR QUE EXISTE: montar cenários rapidamente (um aprovado em mês fechado, dois lançamentos do mesmo item...).
 * CONCEITOS:
 *   - Por padrão nasce RASCUNHO, num item novo ([Invariante I3]). `doItem()` escolhe o item.
 *   - `aprovado()` grava aprovado_por/aprovado_em de um usuário revisor: a factory respeita a
 *     constraint da [Invariante I1]. Só testes usam este atalho; o seeder nunca aprova nada.
 *
 * @extends Factory<Lancamento>
 */
final class LancamentoFactory extends Factory
{
    protected $model = Lancamento::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'tipo_id' => TipoLancamento::factory(),
            'descricao' => 'Lançamento de teste '.fake()->numerify('###'),
            'valor' => Dinheiro::de('100.00'),
            'data_competencia' => now()->startOfMonth()->toDateString(),
            'origem' => OrigemLancamento::Form,
            'status' => StatusLancamento::Rascunho,
        ];
    }

    public function valor(string $valor): static
    {
        return $this->state(fn (): array => ['valor' => Dinheiro::de($valor)]);
    }

    public function competencia(string $data): static
    {
        return $this->state(fn (): array => ['data_competencia' => $data]);
    }

    public function aprovado(?User $aprovador = null): static
    {
        return $this->state(fn (): array => [
            'status' => StatusLancamento::Aprovado,
            'aprovado_por' => $aprovador !== null ? $aprovador->id : User::factory()->revisor(),
            'aprovado_em' => now(),
        ]);
    }

    /** [Invariante I3] O lançamento pertence a este item (sem isso, a factory cria um item novo). */
    public function doItem(Item $item): static
    {
        return $this->state(fn (): array => ['item_id' => $item->id]);
    }
}
