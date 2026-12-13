<?php

declare(strict_types=1);

namespace App\Http\Requests\Recorrencias;

use App\Data\DadosRecorrencia;
use App\Models\LancamentoRecorrente;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * O QUE É: validação de formato do cadastro/edição de recorrência (Spec 09 RN-01).
 * POR QUE EXISTE: controller fino; o schema Zod `src/schemas/recorrencia.ts` espelha estas regras
 *   (exportadas por `php artisan schemas:exportar`).
 * QUEM USA: RecorrenciaController::store e ::update.
 * CONCEITOS:
 *   - [Invariante I5] `valor` chega como STRING ("3000.00"), nunca número JSON.
 *   - "Funcionário e tipo ativos" é regra de negócio: fica em ValidarRecorrencia (Action).
 */
final class SalvarRecorrenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $recorrencia = $this->route('recorrencia');

        return $recorrencia instanceof LancamentoRecorrente
            ? (bool) $this->user()?->can('update', $recorrencia)
            : (bool) $this->user()?->can('create', LancamentoRecorrente::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'funcionario_id' => ['required', 'integer'],
            'tipo_id' => ['required', 'integer'],
            'descricao' => ['nullable', 'string', 'max:255'],
            'valor' => ['required', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
            'dia_do_mes' => ['required', 'integer', 'min:1', 'max:31'],
            'inicio' => ['required', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'ativo' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'valor.string' => 'Envie o valor como texto, por exemplo "3000.00" (nunca como número).',
            'valor.regex' => 'Use até 2 casas decimais com ponto, por exemplo "3000.00".',
            'dia_do_mes.max' => 'O dia vai de 1 a 31 (31 em fevereiro vira o último dia do mês).',
            'fim.after_or_equal' => 'O fim não pode ser antes do início.',
        ];
    }

    public function paraDados(): DadosRecorrencia
    {
        return new DadosRecorrencia(
            funcionarioId: $this->integer('funcionario_id'),
            tipoId: $this->integer('tipo_id'),
            descricao: $this->string('descricao')->toString(),
            valor: Dinheiro::de($this->string('valor')->toString()),
            diaDoMes: $this->integer('dia_do_mes'),
            inicio: $this->dataOuNulo('inicio') ?? throw new LogicException('inicio já foi validado como obrigatório.'),
            fim: $this->dataOuNulo('fim'),
            ativo: $this->has('ativo') ? $this->boolean('ativo') : true,
        );
    }

    private function dataOuNulo(string $campo): ?CarbonImmutable
    {
        $data = $this->date($campo, 'Y-m-d');

        return $data instanceof Carbon ? $data->toImmutable()->startOfDay() : null;
    }
}
