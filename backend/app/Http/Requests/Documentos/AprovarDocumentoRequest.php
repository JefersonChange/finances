<?php

declare(strict_types=1);

namespace App\Http\Requests\Documentos;

use App\Data\LancamentoDaRevisao;
use App\Http\Requests\Lancamentos\SalvarLancamentoRequest;
use App\Models\Documento;
use App\Support\Dinheiro;
use App\Support\Percentual;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * O QUE É: validação de "Aprovar" na revisão (Spec 08 seção 7).
 * POR QUE EXISTE: formato de cada lançamento (mesmas regras do SalvarLancamentoRequest: valor como
 *   texto decimal, percentual com 2 casas) e dos itens ignorados (motivo de 3 a 200, RN-08). As
 *   regras de negócio (rateio soma 100, mês fechado, soma ≤ total) ficam nas Actions.
 */
final class AprovarDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $documento = $this->route('documento');

        return $documento instanceof Documento && (bool) $this->user()?->can('revisar', $documento);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'campos' => ['required', 'array'],
            'campos.*' => ['nullable', 'string', 'max:255'],
            'campos.valor_total' => ['required', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
            'lancamentos' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'lancamentos.*.tipo_id' => ['required', 'integer', 'exists:tipos_lancamento,id'],
            'lancamentos.*.descricao' => ['required', 'string', 'min:1', 'max:255'],
            'lancamentos.*.valor' => ['required', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
            'lancamentos.*.data_competencia' => ['required', 'date_format:Y-m-d'],
            'lancamentos.*.itens_indices' => ['sometimes', 'array', 'list'],
            'lancamentos.*.itens_indices.*' => ['integer', 'min:0'],
            'lancamentos.*.rateios' => ['present', 'array', 'list'],
            'lancamentos.*.rateios.*.funcionario_id' => ['required', 'integer'],
            'lancamentos.*.rateios.*.percentual' => ['required', 'string', 'regex:'.Percentual::REGEX],
            'ignorados' => ['sometimes', 'array', 'list'],
            'ignorados.*.indice' => ['required', 'integer', 'min:0'],
            'ignorados.*.motivo' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'lancamentos.*.valor.regex' => 'Use até 2 casas decimais com ponto, por exemplo "123.45".',
            'ignorados.*.motivo.min' => 'Explique em pelo menos 3 caracteres por que o item foi ignorado.',
        ];
    }

    /** @return array<string, string|null> */
    public function campos(): array
    {
        $campos = [];
        foreach ((array) $this->input('campos', []) as $nome => $valor) {
            $campos[(string) $nome] = is_string($valor) && $valor !== '' ? $valor : null;
        }

        return $campos;
    }

    /**
     * Converte o array já validado pelas rules() em objetos tipados.
     *
     * @return list<LancamentoDaRevisao>
     */
    public function lancamentos(): array
    {
        /** @var list<array{tipo_id: int|string, descricao: string, valor: string, data_competencia: string, rateios?: mixed, itens_indices?: list<int|string>}> $entrada */
        $entrada = $this->validated('lancamentos', []);
        $lista = [];
        foreach ($entrada as $l) {
            $lista[] = new LancamentoDaRevisao(
                tipoId: (int) $l['tipo_id'],
                descricao: $l['descricao'],
                valor: Dinheiro::de($l['valor']),
                dataCompetencia: CarbonImmutable::createFromFormat('!Y-m-d', $l['data_competencia']) ?: CarbonImmutable::now(),
                rateios: SalvarLancamentoRequest::linhasRateio($l['rateios'] ?? []),
                itensIndices: array_map(fn (int|string $i): int => (int) $i, $l['itens_indices'] ?? []),
            );
        }

        return $lista;
    }

    /** @return list<array{indice: int, motivo: string}> */
    public function ignorados(): array
    {
        /** @var list<array{indice: int|string, motivo: string}> $entrada */
        $entrada = $this->validated('ignorados', []);
        $lista = [];
        foreach ($entrada as $i) {
            $lista[] = ['indice' => (int) $i['indice'], 'motivo' => trim($i['motivo'])];
        }

        return $lista;
    }
}
