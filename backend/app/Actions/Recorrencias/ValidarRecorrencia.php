<?php

declare(strict_types=1);

namespace App\Actions\Recorrencias;

use App\Data\DadosRecorrencia;
use App\Models\Funcionario;
use App\Models\TipoLancamento;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: regras de cadastro da recorrência que dependem do banco.
 * POR QUE EXISTE: [Spec 09 RN-01] funcionário e tipo precisam existir e estar ATIVOS. O
 *   FormRequest valida o formato; aqui fica a regra (e ela vale para qualquer chamador).
 * QUEM USA: CriarRecorrencia, AtualizarRecorrencia.
 */
final class ValidarRecorrencia
{
    public function executar(DadosRecorrencia $dados): void
    {
        $erros = [];

        $funcionario = Funcionario::query()->find($dados->funcionarioId);
        if ($funcionario === null || ! $funcionario->ativo) {
            $erros['funcionario_id'] = 'Escolha um funcionário ativo.';
        }

        $tipo = TipoLancamento::query()->find($dados->tipoId);
        if ($tipo === null || ! $tipo->ativo) {
            $erros['tipo_id'] = 'Escolha um tipo de lançamento ativo.';
        }

        if ($dados->valor->isNegativeOrZero()) {
            $erros['valor'] = 'O valor precisa ser maior que zero.';
        }

        if ($dados->fim !== null && $dados->fim->lessThan($dados->inicio)) {
            $erros['fim'] = 'O fim não pode ser antes do início.';
        }

        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }
    }
}
