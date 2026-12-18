<?php

declare(strict_types=1);

namespace App\Http\Requests\Lancamentos;

use App\Enums\DirecaoLancamento;
use App\Enums\OrigemLancamento;
use App\Enums\StatusLancamento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * O QUE É: validação dos filtros da lista de lançamentos (query string).
 * POR QUE EXISTE: Spec 04 RN-16. Filtro inválido vira 422 em vez de ser ignorado em silêncio.
 *   `sem_comprovante` alimenta a tela Avisos (RN-20) sem criar outra rota.
 * QUEM USA: LancamentoController::index.
 */
final class ListarLancamentosRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item_id' => ['nullable', 'integer'],
            'tipo_id' => ['nullable', 'integer'],
            'direcao' => ['nullable', Rule::in(DirecaoLancamento::valores())],
            'status' => ['nullable', Rule::in(StatusLancamento::valores())],
            'origem' => ['nullable', Rule::in(OrigemLancamento::valores())],
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
            'q' => ['nullable', 'string', 'max:100'],
            // [Spec 04 RN-20] 1 = só lançamentos sem nenhum comprovante (tela Avisos).
            'sem_comprovante' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{item_id: int|null, tipo_id: int|null, direcao: string|null, status: string|null, origem: string|null, de: string|null, ate: string|null, q: string|null, sem_comprovante: bool}
     */
    public function filtros(): array
    {
        return [
            'item_id' => $this->filled('item_id') ? $this->integer('item_id') : null,
            'tipo_id' => $this->filled('tipo_id') ? $this->integer('tipo_id') : null,
            'direcao' => $this->textoOuNulo('direcao'),
            'status' => $this->textoOuNulo('status'),
            'origem' => $this->textoOuNulo('origem'),
            'de' => $this->textoOuNulo('de'),
            'ate' => $this->textoOuNulo('ate'),
            'q' => $this->textoOuNulo('q'),
            'sem_comprovante' => $this->boolean('sem_comprovante'),
        ];
    }

    public function porPagina(): int
    {
        return $this->filled('per_page') ? $this->integer('per_page') : 25;
    }

    private function textoOuNulo(string $campo): ?string
    {
        return $this->filled($campo) ? $this->string($campo)->toString() : null;
    }
}
