<?php

declare(strict_types=1);

namespace App\Http\Requests\Funcionarios;

use App\Data\DadosFuncionario;
use App\Models\Funcionario;
use App\Rules\CpfValido;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * O QUE É: validação de entrada para criar (POST) ou editar (PATCH) um funcionário.
 * POR QUE EXISTE: Spec 02 RN-01 e RN-02. O schema Zod do front (F2) espelha estas regras.
 * QUEM USA: FuncionarioController::store e ::update.
 * CONCEITOS:
 *   - CPF duplicado é conferido na Action (precisa do hash), não aqui.
 *   - [Decisão] PATCH recebe o funcionário completo, como em SalvarLancamentoRequest.
 */
final class SalvarFuncionarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $funcionario = $this->route('funcionario');

        return $funcionario instanceof Funcionario
            ? (bool) $this->user()?->can('update', $funcionario)
            : (bool) $this->user()?->can('create', Funcionario::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'min:3', 'max:150'],
            'cpf' => ['required', 'string', new CpfValido],
            'cargo' => ['required', 'string', 'max:100'],
            'centro_custo' => ['nullable', 'string', 'max:50'],
            'admitido_em' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'desligado_em' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:admitido_em'],
            'ativo' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'admitido_em.before_or_equal' => 'A data de admissão não pode estar no futuro.',
            'desligado_em.after_or_equal' => 'A data de desligamento não pode ser antes da admissão.',
        ];
    }

    public function paraDados(): DadosFuncionario
    {
        return new DadosFuncionario(
            nome: $this->string('nome')->toString(),
            cpf: $this->string('cpf')->toString(),
            cargo: $this->string('cargo')->toString(),
            centroCusto: $this->filled('centro_custo') ? $this->string('centro_custo')->toString() : null,
            admitidoEm: $this->dataOuNulo('admitido_em') ?? throw new LogicException('admitido_em já foi validada como obrigatória.'),
            desligadoEm: $this->dataOuNulo('desligado_em'),
            ativo: $this->has('ativo') ? $this->boolean('ativo') : true,
        );
    }

    private function dataOuNulo(string $campo): ?CarbonImmutable
    {
        $data = $this->date($campo, 'Y-m-d');

        return $data instanceof Carbon ? $data->toImmutable()->startOfDay() : null;
    }
}
