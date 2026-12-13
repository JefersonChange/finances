<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosLancamento;
use App\Enums\OrigemLancamento;
use App\Enums\StatusLancamento;
use App\Exceptions\ConflitoException;
use App\Models\Lancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: edita um lançamento que ainda é RASCUNHO.
 * POR QUE EXISTE: [Spec 04 RN-06] só rascunho é editável. Aprovado em mês aberto: o admin
 *   desaprova primeiro (RN-17). Aprovado em mês fechado: AJUSTE (RN-14).
 * QUEM USA: LancamentoController::update.
 * CONCEITOS:
 *   - `lockForUpdate()` (SELECT ... FOR UPDATE): trava a linha até o fim da transação. Se alguém
 *     aprovar o lançamento no mesmo instante, uma das duas operações espera a outra terminar e
 *     depois enxerga o status novo, em vez das duas acharem que era rascunho.
 *   - [Spec 04 RN-07] O item não muda na edição (ADR 12).
 *   - Num AJUSTE, o tipo e a competência não mudam (são definidos pela regra do ajuste, RN-14).
 */
final class AtualizarRascunhoLancamento
{
    public function __construct(
        private readonly GarantirCompetenciaAberta $garantirCompetenciaAberta,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(Lancamento $lancamento, DadosLancamento $dados, User $ator): Lancamento
    {
        return DB::transaction(function () use ($lancamento, $dados, $ator): Lancamento {
            $atual = Lancamento::query()->whereKey($lancamento->id)->lockForUpdate()->firstOrFail();

            if ($atual->status !== StatusLancamento::Rascunho) {
                throw new ConflitoException('Só rascunho pode ser editado. Para corrigir um aprovado, desaprove-o (mês aberto) ou ajuste-o (mês fechado).');
            }

            $ehAjuste = $atual->origem === OrigemLancamento::Ajuste;
            $competencia = $ehAjuste ? $atual->data_competencia : $dados->dataCompetencia;

            if (! $ehAjuste) {
                // Nem sair de um mês fechado nem entrar em um.
                $this->garantirCompetenciaAberta->executar($atual->data_competencia);
                $this->garantirCompetenciaAberta->executar($competencia);
            }

            $this->validarValor($dados, $ehAjuste);
            $this->validarTipo($atual, $dados, $ehAjuste);

            // [Spec 04 RN-07] O item vem da tela do item e não muda: para trocar, exclua e cadastre de novo.
            if ($dados->itemId !== $atual->item_id) {
                throw ValidationException::withMessages(['item_id' => 'O item de um lançamento não muda. Exclua o rascunho e cadastre no outro item.']);
            }

            $antes = $atual->dadosAuditaveis();

            $atual->fill([
                'tipo_id' => $dados->tipoId,
                'descricao' => trim($dados->descricao),
                'valor' => $dados->valor,
                'data_competencia' => $competencia,
                'data_pagamento' => $dados->dataPagamento,
                'observacao' => $dados->observacao,
            ])->save();

            $this->auditoria->executar('lancamento.atualizado', $atual, $ator, [
                'antes' => $antes,
                'depois' => $atual->dadosAuditaveis(),
            ]);

            return $atual;
        });
    }

    private function validarValor(DadosLancamento $dados, bool $ehAjuste): void
    {
        if ($ehAjuste ? $dados->valor->isZero() : ! $dados->valor->isPositive()) {
            throw ValidationException::withMessages([
                'valor' => $ehAjuste ? 'O ajuste não pode ser zero.' : 'O valor deve ser maior que zero.',
            ]);
        }
    }

    private function validarTipo(Lancamento $atual, DadosLancamento $dados, bool $ehAjuste): void
    {
        if ($dados->tipoId === $atual->tipo_id) {
            return; // manter um tipo que foi desativado depois é permitido
        }

        if ($ehAjuste) {
            throw ValidationException::withMessages(['tipo_id' => 'O ajuste usa sempre o tipo do lançamento original.']);
        }

        $tipo = TipoLancamento::query()->find($dados->tipoId);

        if ($tipo === null || ! $tipo->ativo) {
            throw ValidationException::withMessages(['tipo_id' => 'Escolha um tipo de lançamento ativo.']);
        }
    }
}
