<?php

declare(strict_types=1);

namespace App\Http\Requests\Auditoria;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * O QUE É: validação dos filtros da tela de Auditoria.
 * POR QUE EXISTE: Spec 01 seção 7 (`?causer=&acao=&alvo_tipo=&de=&ate=`). Só admin (matriz).
 * QUEM USA: AuditoriaController::index.
 */
final class ListarAuditoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('ver-auditoria');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'causer' => ['nullable', 'integer'],
            'acao' => ['nullable', 'string', 'max:100'],
            'alvo_tipo' => ['nullable', Rule::in(['usuario', 'funcionario', 'tipo_lancamento', 'lancamento'])],
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function porPagina(): int
    {
        return $this->filled('per_page') ? $this->integer('per_page') : 50;
    }
}
