<?php

declare(strict_types=1);

namespace App\Http\Requests\Relatorios;

use App\Reports\FiltroRelatorio;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * O QUE É: validação dos filtros dos relatórios: `de`, `ate` (AAAA-MM), `base`, `funcionario_id`,
 *   `direcao`, `formato`.
 * POR QUE EXISTE: [Spec 10 seção 7] todas as rotas de relatório aceitam os mesmos filtros; validar
 *   num lugar só garante que "período" signifique o mesmo em todas.
 * QUEM USA: RelatorioController.
 * CONCEITOS:
 *   - Sem `de`/`ate`: o mês corrente (de = ate = mês atual).
 *   - Período máximo de 60 meses: evita um `generate_series` gigante por engano.
 *   - `formato=csv` devolve text/csv (RN-17).
 */
final class FiltroRelatorioRequest extends FormRequest
{
    public function authorize(): bool
    {
        // [Spec 10 seção 3] Todos os papéis veem relatórios; a rota já exige login.
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'de' => ['nullable', 'date_format:Y-m'],
            'ate' => ['nullable', 'date_format:Y-m'],
            'base' => ['nullable', Rule::in([FiltroRelatorio::BASE_COMPETENCIA, FiltroRelatorio::BASE_PAGAMENTO])],
            'funcionario_id' => ['nullable', 'integer'],
            'direcao' => ['nullable', Rule::in(['CUSTO', 'RETORNO'])],
            'formato' => ['nullable', Rule::in(['json', 'csv'])],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            [$de, $ate] = $this->meses();
            if ($ate->lessThan($de)) {
                $validator->errors()->add('ate', 'O mês final não pode ser antes do inicial.');
            } elseif ($de->diffInMonths($ate) > 60) {
                $validator->errors()->add('ate', 'Escolha um período de até 60 meses.');
            }
        }];
    }

    public function filtro(?int $funcionarioId = null): FiltroRelatorio
    {
        [$de, $ate] = $this->meses();

        return new FiltroRelatorio(
            $de,
            $ate,
            $this->string('base')->toString() ?: FiltroRelatorio::BASE_COMPETENCIA,
            $funcionarioId ?? ($this->filled('funcionario_id') ? $this->integer('funcionario_id') : null),
        );
    }

    public function direcao(): ?string
    {
        return $this->filled('direcao') ? $this->string('direcao')->toString() : null;
    }

    public function querCsv(): bool
    {
        return $this->string('formato')->toString() === 'csv';
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function meses(): array
    {
        $atual = CarbonImmutable::now()->startOfMonth();
        $de = $this->mes('de') ?? $this->mes('ate') ?? $atual;
        $ate = $this->mes('ate') ?? ($this->mes('de') !== null ? $de : $atual);

        return [$de, $ate];
    }

    private function mes(string $campo): ?CarbonImmutable
    {
        $texto = $this->query($campo);
        if (! is_string($texto) || preg_match('/^\d{4}-\d{2}$/', $texto) !== 1) {
            return null;
        }

        $data = CarbonImmutable::createFromFormat('!Y-m', $texto);

        return $data;
    }
}
