<?php

declare(strict_types=1);

namespace App\Actions\Lancamentos;

use App\Exceptions\ConflitoException;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: aprova vários rascunhos de uma vez, um por um, e informa o que deu certo e o que não.
 * POR QUE EXISTE: Spec 04 seção 7 (`aprovar-lote`), usada pela tela de recorrências (Spec 09).
 *   Continua sendo a pessoa que aprova: é um clique humano para N itens, cada um passando pela
 *   MESMA AprovarLancamento (I1). Um item com problema não impede os outros.
 * QUEM USA: LancamentoController::aprovarLote.
 */
final class AprovarLancamentosEmLote
{
    public function __construct(private readonly AprovarLancamento $aprovar) {}

    /**
     * @param  list<int>  $ids
     * @return array{aprovados: list<int>, falhas: list<array{id: int, motivo: string}>}
     */
    public function executar(array $ids, User $aprovador): array
    {
        $aprovados = [];
        $falhas = [];

        foreach (array_values(array_unique($ids)) as $id) {
            $lancamento = Lancamento::query()->find($id);

            if ($lancamento === null) {
                $falhas[] = ['id' => $id, 'motivo' => 'Lançamento não encontrado.'];

                continue;
            }

            try {
                // Cada item na sua própria transação (dentro de AprovarLancamento).
                $this->aprovar->executar($lancamento, $aprovador);
                $aprovados[] = $id;
            } catch (ConflitoException|AuthorizationException $e) {
                $falhas[] = ['id' => $id, 'motivo' => $e->getMessage()];
            } catch (ValidationException $e) {
                $falhas[] = ['id' => $id, 'motivo' => implode(' ', $e->validator->errors()->all())];
            }
        }

        return ['aprovados' => $aprovados, 'falhas' => $falhas];
    }
}
