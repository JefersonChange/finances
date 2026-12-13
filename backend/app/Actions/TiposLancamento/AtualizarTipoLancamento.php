<?php

declare(strict_types=1);

namespace App\Actions\TiposLancamento;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosTipoLancamento;
use App\Exceptions\ConflitoException;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: edita um tipo de lançamento.
 * POR QUE EXISTE: Spec 03 RN-02 e RN-03.
 * QUEM USA: TipoLancamentoController::update.
 * CONCEITOS:
 *   - [Spec 03 RN-03] A direção não muda depois que o tipo tem lançamentos: mudar de CUSTO para
 *     RETORNO inverteria o sinal de números já aprovados. Recorrências entram nesta regra na F5.
 */
final class AtualizarTipoLancamento
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(TipoLancamento $tipo, DadosTipoLancamento $dados, User $ator): TipoLancamento
    {
        $normalizado = TipoLancamento::normalizarNome($dados->nome);

        $duplicado = TipoLancamento::query()
            ->where('nome_normalizado', $normalizado)
            ->where('direcao', $dados->direcao)
            ->whereKeyNot($tipo->id)
            ->exists();

        if ($duplicado) {
            throw CriarTipoLancamento::erroDuplicado();
        }

        try {
            return DB::transaction(function () use ($tipo, $dados, $normalizado, $ator): TipoLancamento {
                if ($dados->direcao !== $tipo->direcao && $tipo->lancamentos()->exists()) {
                    throw new ConflitoException('A direção não pode mudar: este tipo já tem lançamentos.');
                }

                $antes = $tipo->only(['nome', 'direcao', 'descricao', 'ativo']);

                $tipo->fill([
                    'nome' => trim($dados->nome),
                    'nome_normalizado' => $normalizado,
                    'direcao' => $dados->direcao,
                    'descricao' => $dados->descricao,
                    'ativo' => $dados->ativo,
                ])->save();

                $this->auditoria->executar('tipo_lancamento.atualizado', $tipo, $ator, [
                    'antes' => $antes,
                    'depois' => $tipo->only(['nome', 'direcao', 'descricao', 'ativo']),
                ]);

                return $tipo;
            });
        } catch (UniqueConstraintViolationException) {
            throw CriarTipoLancamento::erroDuplicado();
        }
    }
}
