<?php

declare(strict_types=1);

namespace App\Http\Requests\Lancamentos;

use App\Data\LinhaRateio;
use App\Models\Lancamento;
use App\Support\Dinheiro;
use App\Support\Percentual;
use Brick\Money\Money;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação do pedido de ajuste de um lançamento de mês fechado.
 * POR QUE EXISTE: Spec 04 RN-14. O cliente informa o valor FINAL correto; a Action calcula a diferença.
 * QUEM USA: LancamentoController::ajustar.
 * CONCEITOS:
 *   - `valor_final` pode ser "0.00" (o gasto não aconteceu): o ajuste será o original negativo.
 *   - `rateios` é opcional: sem ele, o ajuste copia o rateio do original.
 */
final class AjustarLancamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lancamento = $this->route('lancamento');

        return $lancamento instanceof Lancamento && (bool) $this->user()?->can('ajustar', $lancamento);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'valor_final' => ['required', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
            'descricao' => ['required', 'string', 'min:1', 'max:255'],
            'rateios' => ['nullable', 'array', 'list'],
            'rateios.*' => ['array:funcionario_id,percentual'],
            'rateios.*.funcionario_id' => ['required', 'integer'],
            'rateios.*.percentual' => ['required', 'string', 'regex:'.Percentual::REGEX],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'valor_final.string' => 'Envie o valor como texto, por exemplo "450.00" (nunca como número).',
            'valor_final.regex' => 'Use até 2 casas decimais com ponto, por exemplo "450.00".',
        ];
    }

    public function valorFinal(): Money
    {
        return Dinheiro::de($this->string('valor_final')->toString());
    }

    /** @return list<LinhaRateio>|null null = copiar do original */
    public function rateios(): ?array
    {
        return $this->filled('rateios') ? SalvarLancamentoRequest::linhasRateio($this->input('rateios')) : null;
    }
}
