<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrigemLancamento;
use App\Enums\StatusLancamento;
use App\Models\Funcionario;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * O QUE É: fábrica de lançamentos fictícios para TESTES.
 * POR QUE EXISTE: montar cenários rapidamente (um aprovado em mês fechado, um rascunho sem rateio...).
 * CONCEITOS:
 *   - Por padrão nasce RASCUNHO, sem rateio. `comRateio()` acrescenta as linhas.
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

    /**
     * Acrescenta linhas de rateio depois de criar.
     *
     * @param  array<int, array{Funcionario, string}>  $linhas  [[funcionario, "60.00"], ...]
     */
    public function comRateio(array $linhas): static
    {
        return $this->afterCreating(function (Lancamento $lancamento) use ($linhas): void {
            foreach ($linhas as [$funcionario, $percentual]) {
                $lancamento->rateios()->create(['funcionario_id' => $funcionario->id, 'percentual' => $percentual]);
            }
        });
    }

    /** Atalho: 100% para um funcionário (criado na hora se não for informado). */
    public function rateioInteiro(?Funcionario $funcionario = null): static
    {
        return $this->afterCreating(function (Lancamento $lancamento) use ($funcionario): void {
            $lancamento->rateios()->create([
                'funcionario_id' => ($funcionario ?? Funcionario::factory()->create())->id,
                'percentual' => '100.00',
            ]);
        });
    }
}
