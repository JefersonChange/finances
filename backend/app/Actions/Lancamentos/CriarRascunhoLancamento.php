<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosLancamento;
use App\Enums\OrigemLancamento;
use App\Enums\StatusLancamento;
use App\Exceptions\ConflitoException;
use App\Models\Documento;
use App\Models\Lancamento;
use App\Models\Rateio;
use App\Models\TipoLancamento;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Percentual;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * O QUE É: cria um lançamento SEMPRE como RASCUNHO (proposta).
 * POR QUE EXISTE: [ADR 1] é a porta única de entrada de lançamentos. Formulário (F1/F2), MCP (F6),
 *   recorrência (F5) e ajuste chamam esta mesma Action, mudando só a `origem`.
 *   [ADR 11] Extração NÃO chama esta Action: o comprovante entra primeiro, preenche o formulário,
 *   e só o salvar (com `documento_ids`) cria o rascunho.
 *   Nenhum caminho cria um lançamento já aprovado.
 * QUEM USA: LancamentoController::store, CriarAjusteLancamento (e, nas próximas fases, Jobs e tools MCP).
 * REGRAS: Spec 04 RN-01, RN-02, RN-10, RN-12, RN-13, RN-15; Spec 03 RN-05.
 * CONCEITOS:
 *   - Idempotência (RN-13): o cliente manda uma `idempotency_key`; se ela já existe com o MESMO
 *     conteúdo, devolvemos o lançamento existente em vez de criar outro (reenvio após queda de
 *     rede, clique duplo). Com conteúdo diferente, é conflito (409).
 *     Quem chama sabe se foi criado agora por `$lancamento->wasRecentlyCreated` (201 ou 200).
 * VEJA TAMBÉM: docs/specs/04-lancamentos-e-rateio.md, docs/adr/0001-proposta-vs-fato.md.
 */
final class CriarRascunhoLancamento
{
    public function __construct(
        private readonly ValidarRateio $validarRateio,
        private readonly GarantirCompetenciaAberta $garantirCompetenciaAberta,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    /**
     * @param  User|null  $criador  null só quando quem cria é o sistema (recorrência, F5)
     * @param  int|null  $ajustaLancamentoId  obrigatório quando origem = AJUSTE (e só nesse caso)
     * @param  list<int>  $documentoIds  comprovantes enviados no cadastro (ainda sem lançamento)
     */
    public function executar(
        DadosLancamento $dados,
        OrigemLancamento $origem,
        ?User $criador,
        ?int $ajustaLancamentoId = null,
        array $documentoIds = [],
    ): Lancamento {
        if ($dados->idempotencyKey !== null) {
            $existente = $this->buscarIdempotente($dados);
            if ($existente !== null) {
                return $existente;
            }
        }

        $this->validarValor($dados, $origem);
        $this->validarTipo($dados, $origem);

        if ($origem !== OrigemLancamento::Ajuste) {
            $this->garantirCompetenciaAberta->executar($dados->dataCompetencia);
        }

        $rateios = $this->validarRateio->executar($dados->rateios);

        try {
            return DB::transaction(function () use ($dados, $origem, $criador, $ajustaLancamentoId, $rateios, $documentoIds): Lancamento {
                $lancamento = new Lancamento([
                    'tipo_id' => $dados->tipoId,
                    'descricao' => trim($dados->descricao),
                    'valor' => $dados->valor,
                    'data_competencia' => $dados->dataCompetencia,
                    'data_pagamento' => $dados->dataPagamento,
                    'observacao' => $dados->observacao,
                    'idempotency_key' => $dados->idempotencyKey,
                ]);
                // Campos fora do #[Fillable], atribuídos de propósito só aqui (ADR 1, RN-02).
                $lancamento->origem = $origem;
                $lancamento->status = StatusLancamento::Rascunho;
                $lancamento->criado_por = $criador?->id;
                $lancamento->ajusta_lancamento_id = $ajustaLancamentoId;
                $lancamento->save();

                $lancamento->rateios()->createMany($rateios);
                if ($criador !== null) {
                    $this->vincularDocumentos($lancamento, $criador, $documentoIds);
                }

                $this->auditoria->executar('lancamento.criado', $lancamento, $criador, [
                    'depois' => $lancamento->dadosAuditaveis(),
                ]);

                return $lancamento;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Duas requisições com a mesma chave chegaram juntas e só uma gravou: a outra cai aqui.
            if ($dados->idempotencyKey !== null) {
                $existente = $this->buscarIdempotente($dados);
                if ($existente !== null) {
                    return $existente;
                }
            }

            throw $e;
        }
    }

    /**
     * @param  list<int>  $documentoIds
     */
    private function vincularDocumentos(Lancamento $lancamento, User $criador, array $documentoIds): void
    {
        if ($documentoIds === []) {
            return;
        }

        $atualizados = Documento::query()
            ->whereIn('id', $documentoIds)
            ->whereNull('lancamento_id')
            ->where('enviado_por', $criador->id)
            ->update(['lancamento_id' => $lancamento->id]);

        if ($atualizados !== count($documentoIds)) {
            throw ValidationException::withMessages([
                'documento_ids' => 'Um ou mais comprovantes não puderam ser ligados a este lançamento.',
            ]);
        }
    }

    /** [Spec 04 RN-12, RN-14] Positivo sempre; negativo só em AJUSTE; zero nunca. */
    private function validarValor(DadosLancamento $dados, OrigemLancamento $origem): void
    {
        if ($origem === OrigemLancamento::Ajuste) {
            if ($dados->valor->isZero()) {
                throw ValidationException::withMessages(['valor' => 'O ajuste não pode ser zero.']);
            }

            return;
        }

        if (! $dados->valor->isPositive()) {
            throw ValidationException::withMessages(['valor' => 'O valor deve ser maior que zero.']);
        }
    }

    /** [Spec 03 RN-05] Tipo inativo não entra em lançamento novo. O ajuste usa o tipo do original. */
    private function validarTipo(DadosLancamento $dados, OrigemLancamento $origem): void
    {
        $tipo = TipoLancamento::query()->find($dados->tipoId);

        if ($tipo === null) {
            throw ValidationException::withMessages(['tipo_id' => 'Tipo de lançamento não encontrado.']);
        }

        if (! $tipo->ativo && $origem !== OrigemLancamento::Ajuste) {
            throw ValidationException::withMessages(['tipo_id' => 'Este tipo está inativo e não aceita lançamentos novos.']);
        }
    }

    /**
     * [Spec 04 RN-13] Mesmo conteúdo → devolve o existente. Conteúdo diferente → 409.
     */
    private function buscarIdempotente(DadosLancamento $dados): ?Lancamento
    {
        $existente = Lancamento::query()->where('idempotency_key', $dados->idempotencyKey)->first();

        if ($existente === null) {
            return null;
        }

        if ($this->assinatura($dados) !== $this->assinaturaDe($existente)) {
            throw new ConflitoException('Esta chave de idempotência já foi usada com outro conteúdo.');
        }

        return $existente;
    }

    /**
     * "Impressão digital" do conteúdo enviado, no mesmo formato da do lançamento gravado.
     *
     * @return array<string, mixed>
     */
    private function assinatura(DadosLancamento $dados): array
    {
        $rateios = array_map(function ($linha): array {
            try {
                $percentual = Percentual::deCentesimos(Percentual::emCentesimos($linha->percentual));
            } catch (InvalidArgumentException) {
                $percentual = $linha->percentual; // inválido: nunca vai bater com o gravado
            }

            return [$linha->funcionarioId, $percentual];
        }, $dados->rateios);
        sort($rateios);

        return [
            'tipo_id' => $dados->tipoId,
            'descricao' => trim($dados->descricao),
            'valor' => Dinheiro::paraString($dados->valor),
            'data_competencia' => $dados->dataCompetencia->toDateString(),
            'data_pagamento' => $dados->dataPagamento?->toDateString(),
            'observacao' => $dados->observacao,
            'rateios' => $rateios,
        ];
    }

    /** @return array<string, mixed> */
    private function assinaturaDe(Lancamento $lancamento): array
    {
        $rateios = $lancamento->rateios()->get()
            ->map(fn (Rateio $r): array => [$r->funcionario_id, $r->percentual])
            ->all();
        sort($rateios);

        return [
            'tipo_id' => $lancamento->tipo_id,
            'descricao' => $lancamento->descricao,
            'valor' => Dinheiro::paraString($lancamento->valor),
            'data_competencia' => $lancamento->data_competencia->toDateString(),
            'data_pagamento' => $lancamento->data_pagamento?->toDateString(),
            'observacao' => $lancamento->observacao,
            'rateios' => $rateios,
        ];
    }
}
