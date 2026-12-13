<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Enums\StatusLancamento;
use App\Exceptions\ConflitoException;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: transforma uma proposta (RASCUNHO) em fato (APROVADO).
 * POR QUE EXISTE: [Invariante I1, ADR 1] SÓ UMA PESSOA aprova. O parâmetro `$aprovador` é um
 *   User obrigatório (não aceita null), e esta Action é a ÚNICA no código que escreve
 *   `status = APROVADO`. Nenhum Job, comando, seed ou tool MCP a chama (I2).
 * QUEM USA: LancamentoController::aprovar, AprovarLancamentosEmLote.
 * REGRAS: Spec 04 RN-03, RN-04, RN-08, RN-15 (I7); Spec 01 RN-13.
 *   [Invariante I3] O item já é obrigatório desde o rascunho (`item_id NOT NULL`); aprovar não
 *   precisa conferir rateio (ADR 12: o rateio e a I4 saíram).
 * CONCEITOS:
 *   - Defesa em camadas: a Policy já barra quem não é admin/revisor no HTTP, mas a Action confere
 *     de novo, porque outras portas (fila, MCP) não passam pela Policy do Controller.
 *     E o CHECK `lancamentos_aprovado_tem_aprovador` no banco é a última barreira.
 *   - `lockForUpdate()`: se dois revisores clicam juntos, o segundo espera, vê APROVADO e recebe
 *     409 (Spec 04 seção 9), em vez de aprovar duas vezes.
 */
final class AprovarLancamento
{
    public function __construct(
        private readonly GarantirCompetenciaAberta $garantirCompetenciaAberta,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(Lancamento $lancamento, User $aprovador): Lancamento
    {
        if (! $aprovador->temPapel(PapelUsuario::Admin, PapelUsuario::Revisor)) {
            throw new AuthorizationException('Só admin ou revisor aprova lançamentos.');
        }

        return DB::transaction(function () use ($lancamento, $aprovador): Lancamento {
            $atual = Lancamento::query()->whereKey($lancamento->id)->lockForUpdate()->firstOrFail();

            if ($atual->status !== StatusLancamento::Rascunho) {
                throw new ConflitoException("Só rascunho pode ser aprovado (status atual: {$atual->status->value}).");
            }

            // O ajuste mora no mês corrente (aberto); qualquer outro precisa de competência aberta.
            if ($atual->origem !== OrigemLancamento::Ajuste) {
                $this->garantirCompetenciaAberta->executar($atual->data_competencia);
            }

            $atual->status = StatusLancamento::Aprovado;
            $atual->aprovado_por = $aprovador->id;
            $atual->aprovado_em = now()->toImmutable();
            $atual->save();

            // [Spec 01 RN-13] Criador e aprovador ficam registrados: dá para ver quando são a mesma pessoa.
            $this->auditoria->executar('lancamento.aprovado', $atual, $aprovador, [
                'criado_por' => $atual->criado_por,
                'aprovado_por' => $aprovador->id,
                'mesma_pessoa' => $atual->criado_por === $aprovador->id,
            ]);

            return $atual;
        });
    }
}
