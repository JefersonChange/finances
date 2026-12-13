<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosLancamento;
use App\Data\LinhaRateio;
use App\Enums\OrigemLancamento;
use App\Enums\PapelUsuario;
use App\Enums\StatusLancamento;
use App\Exceptions\ConflitoException;
use App\Models\Lancamento;
use App\Models\PeriodoFechado;
use App\Models\Rateio;
use App\Models\User;
use Brick\Money\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: corrige um lançamento aprovado de MÊS FECHADO criando um lançamento novo de AJUSTE.
 * POR QUE EXISTE: [Invariante I7, Spec 04 RN-14] o mês fechado não muda; a diferença entra no
 *   mês corrente. Exemplo: original de R$ 500,00 em março (fechado), valor certo R$ 450,00 →
 *   nasce um RASCUNHO de −R$ 50,00 com competência no mês atual, apontando para o original.
 *   O original fica intacto. O ajuste passa pela aprovação humana como qualquer rascunho.
 * QUEM USA: LancamentoController::ajustar.
 * CONCEITOS:
 *   - Valor = final − original. Positivo aumenta, negativo reduz, zero é recusado (nada a ajustar).
 *   - Mesmo tipo do original (a direção não pode mudar no meio de uma correção).
 *   - Sem rateio informado, copia o rateio do original.
 *   - Original de mês ABERTO → 409 "use Desaprovar" (RN-17 é o caminho mais simples).
 * VEJA TAMBÉM: CriarRascunhoLancamento (quem de fato grava), docs/specs/04-lancamentos-e-rateio.md.
 */
final class CriarAjusteLancamento
{
    public function __construct(
        private readonly CriarRascunhoLancamento $criarRascunho,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    /**
     * @param  list<LinhaRateio>|null  $rateios  null = copiar o rateio do original
     */
    public function executar(
        Lancamento $original,
        Money $valorFinal,
        string $descricao,
        ?array $rateios,
        User $ator,
    ): Lancamento {
        if (! $ator->temPapel(PapelUsuario::Admin, PapelUsuario::Revisor)) {
            throw new AuthorizationException('Só admin ou revisor cria ajustes.');
        }

        return DB::transaction(function () use ($original, $valorFinal, $descricao, $rateios, $ator): Lancamento {
            $atual = Lancamento::query()->whereKey($original->id)->lockForUpdate()->firstOrFail();

            if ($atual->status !== StatusLancamento::Aprovado) {
                throw new ConflitoException('Só lançamento aprovado pode ser ajustado.');
            }

            if (! PeriodoFechado::estaFechado($atual->data_competencia)) {
                throw new ConflitoException('O mês deste lançamento está aberto: use Desaprovar e edite o lançamento.');
            }

            $diferenca = $valorFinal->minus($atual->valor);

            if ($diferenca->isZero()) {
                throw new ConflitoException('O valor final é igual ao original: não há nada a ajustar.');
            }

            $ajuste = $this->criarRascunho->executar(
                new DadosLancamento(
                    tipoId: $atual->tipo_id,
                    descricao: $descricao,
                    valor: $diferenca,
                    dataCompetencia: now()->toImmutable()->startOfMonth(),
                    rateios: $rateios ?? $this->copiarRateio($atual),
                ),
                OrigemLancamento::Ajuste,
                $ator,
                ajustaLancamentoId: $atual->id,
            );

            // [Spec 01 RN-09] O ajuste também fica registrado no ORIGINAL, para quem audita a partir dele.
            $this->auditoria->executar('lancamento.ajustado', $atual, $ator, [
                'ajuste_id' => $ajuste->id,
                'valor_original' => (string) $atual->valor->getAmount(),
                'valor_final' => (string) $valorFinal->getAmount(),
                'diferenca' => (string) $diferenca->getAmount(),
            ]);

            return $ajuste;
        });
    }

    /** @return list<LinhaRateio> */
    private function copiarRateio(Lancamento $original): array
    {
        return array_values($original->rateios()->get()
            ->map(fn (Rateio $r): LinhaRateio => new LinhaRateio($r->funcionario_id, $r->percentual))
            ->all());
    }
}
