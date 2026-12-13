<?php

declare(strict_types=1);

namespace App\Http\Requests\Lancamentos;

use App\Data\DadosLancamento;
use App\Models\Lancamento;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * O QUE É: validação de entrada para criar (POST) ou editar (PATCH) um lançamento.
 * POR QUE EXISTE: Spec 04 RN-01, RN-07 e RN-12. O schema Zod do front (F2) espelha estas regras.
 * QUEM USA: LancamentoController::store e ::update.
 * CONCEITOS:
 *   - [Invariante I5] `valor` precisa chegar como STRING ("123.45"). Um número JSON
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
            // [Invariante I3] Todo lançamento pertence a um item (Spec 04 RN-07). Ativo: na Action.
            'item_id' => ['required', 'integer', 'exists:itens,id'],
            'tipo_id' => ['required', 'integer', 'exists:tipos_lancamento,id'],
            'descricao' => ['required', 'string', 'min:1', 'max:255'],
            'valor' => ['required', 'string', 'regex:'.Dinheiro::REGEX_POSITIVO],
            'data_competencia' => ['required', 'date_format:Y-m-d'],
            'data_pagamento' => ['nullable', 'date_format:Y-m-d'],
            'observacao' => ['nullable', 'string', 'max:5000'],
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
            itemId: $this->integer('item_id'),
            tipoId: $this->integer('tipo_id'),
            descricao: $this->string('descricao')->toString(),
            valor: Dinheiro::de($this->string('valor')->toString()),
            dataCompetencia: $this->dataOuNulo('data_competencia') ?? throw new LogicException('data_competencia já foi validada como obrigatória.'),
            dataPagamento: $this->dataOuNulo('data_pagamento'),
            observacao: $this->filled('observacao') ? $this->string('observacao')->toString() : null,
            idempotencyKey: $this->filled('idempotency_key') ? $this->string('idempotency_key')->toString() : null,
        );
    }

    private function dataOuNulo(string $campo): ?CarbonImmutable
    {
        $data = $this->date($campo, 'Y-m-d');

        return $data instanceof Carbon ? $data->toImmutable()->startOfDay() : null;
    }
}
