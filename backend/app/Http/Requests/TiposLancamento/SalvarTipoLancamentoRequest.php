<?php

declare(strict_types=1);

namespace App\Http\Requests\TiposLancamento;

use App\Data\DadosTipoLancamento;
use App\Enums\DirecaoLancamento;
use App\Models\TipoLancamento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * O QUE É: validação de entrada para criar ou editar um tipo de lançamento.
 * POR QUE EXISTE: Spec 03 RN-01. Nome duplicado (normalizado) é conferido na Action.
 * QUEM USA: TipoLancamentoController::store e ::update.
 */
final class SalvarTipoLancamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tipo = $this->route('tipo');

        return $tipo instanceof TipoLancamento
            ? (bool) $this->user()?->can('update', $tipo)
            : (bool) $this->user()?->can('create', TipoLancamento::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'min:2', 'max:80'],
            'direcao' => ['required', Rule::in(DirecaoLancamento::valores())],
            'descricao' => ['nullable', 'string', 'max:500'],
            'ativo' => ['sometimes', 'boolean'],
        ];
    }

    public function paraDados(): DadosTipoLancamento
    {
        return new DadosTipoLancamento(
            nome: $this->string('nome')->toString(),
            direcao: $this->enum('direcao', DirecaoLancamento::class) ?? DirecaoLancamento::Custo,
            descricao: $this->filled('descricao') ? $this->string('descricao')->toString() : null,
            ativo: $this->has('ativo') ? $this->boolean('ativo') : true,
        );
    }
}
