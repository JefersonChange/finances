<?php

declare(strict_types=1);

namespace App\Http\Requests\Lancamentos;

use App\Data\DadosLancamento;
use App\Data\LinhaRateio;
use App\Models\Lancamento;
use App\Support\Dinheiro;
use App\Support\Percentual;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * O QUE É: validação de entrada para criar (POST) ou editar (PATCH) um lançamento.
 * POR QUE EXISTE: Spec 04 RN-01, RN-07 e RN-12. O schema Zod do front (F2) espelha estas regras.
 * QUEM USA: LancamentoController::store e ::update.
 * CONCEITOS:
 *   - [Invariante I5] `valor` e `percentual` precisam chegar como STRING ("123.45"). Um número JSON
 *     (123.45) é recusado com 422: o parser JSON do PHP o transformaria em float.
 *   - [Laravel] authorize() roda ANTES das regras: quem não tem permissão recebe 403 mesmo
 *     mandando um corpo vazio (Spec 01 RN-05).
 *   - [Decisão] O PATCH recebe o lançamento COMPLETO (mesmas regras do POST). O formulário da SPA
 *     sempre envia todos os campos, e uma regra só é mais simples de ensinar e testar.
 *   - Regras de NEGÓCIO (tipo ativo, soma 100, mês fechado) ficam nas Actions, não aqui: elas
 *     valem também para quem cria lançamentos por outras portas (MCP, recorrência).
 * VEJA TAMBÉM: app/Actions/Lancamentos/CriarRascunhoLancamento.php.
 */
final class SalvarLancamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lancamento = $this->route('lancamento');

        return $lancamento instanceof Lancamento
            ? (bool) $this->user()?->can('update', $lancamento)
            : (bool) $this->user()?->can('create', Lancamento::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tipo_id' => ['required', 'integer', 'exists:tipos_lancamento,id'],
            'descricao' => ['required', 'string', 'min:1', 'max:255'],
            'valor' => ['required', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
            'data_competencia' => ['required', 'date_format:Y-m-d'],
            'data_pagamento' => ['nullable', 'date_format:Y-m-d'],
            'observacao' => ['nullable', 'string', 'max:5000'],
            // Lista vazia é aceita: rascunho sem rateio (Spec 04 RN-10).
            'rateios' => ['present', 'array', 'list'],
            'rateios.*' => ['array:funcionario_id,percentual'],
            'rateios.*.funcionario_id' => ['required', 'integer'],
            'rateios.*.percentual' => ['required', 'string', 'regex:'.Percentual::REGEX],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'documento_ids' => ['sometimes', 'array', 'list'],
            'documento_ids.*' => ['integer', 'exists:documentos,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'valor.string' => 'Envie o valor como texto, por exemplo "123.45" (nunca como número).',
            'valor.regex' => 'Use até 2 casas decimais com ponto, por exemplo "123.45".',
            'rateios.*.percentual.string' => 'Envie o percentual como texto, por exemplo "50.00".',
            'rateios.*.percentual.regex' => 'Use um percentual com até 2 casas decimais, por exemplo "33.33".',
        ];
    }

    /** @return list<int> */
    public function documentoIds(): array
    {
        $ids = [];
        foreach ((array) $this->input('documento_ids', []) as $id) {
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    public function paraDados(): DadosLancamento
    {
        return new DadosLancamento(
            tipoId: $this->integer('tipo_id'),
            descricao: $this->string('descricao')->toString(),
            valor: Dinheiro::de($this->string('valor')->toString()),
            dataCompetencia: $this->dataOuNulo('data_competencia') ?? throw new LogicException('data_competencia já foi validada como obrigatória.'),
            dataPagamento: $this->dataOuNulo('data_pagamento'),
            observacao: $this->filled('observacao') ? $this->string('observacao')->toString() : null,
            rateios: self::linhasRateio($this->input('rateios')),
            idempotencyKey: $this->filled('idempotency_key') ? $this->string('idempotency_key')->toString() : null,
        );
    }

    /**
     * Converte `[{funcionario_id, percentual}]` (já validado) em objetos LinhaRateio.
     * Também usado por AjustarLancamentoRequest.
     *
     * @return list<LinhaRateio>
     */
    public static function linhasRateio(mixed $entrada): array
    {
        if (! is_array($entrada)) {
            return [];
        }

        $linhas = [];
        foreach ($entrada as $linha) {
            if (is_array($linha) && is_numeric($linha['funcionario_id'] ?? null) && is_string($linha['percentual'] ?? null)) {
                $linhas[] = new LinhaRateio((int) $linha['funcionario_id'], $linha['percentual']);
            }
        }

        return $linhas;
    }

    private function dataOuNulo(string $campo): ?CarbonImmutable
    {
        $data = $this->date($campo, 'Y-m-d');

        return $data instanceof Carbon ? $data->toImmutable()->startOfDay() : null;
    }
}
