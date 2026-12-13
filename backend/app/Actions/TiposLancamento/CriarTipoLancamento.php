<?php

declare(strict_types=1);

namespace App\Actions\TiposLancamento;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosTipoLancamento;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: cria um tipo de lançamento (categoria de gasto ou de retorno).
 * POR QUE EXISTE: Spec 03 RN-01 e RN-02. O sistema nunca cria tipos sozinho (RN-07).
 * QUEM USA: TipoLancamentoController::store, DatabaseSeeder (só em desenvolvimento).
 * CONCEITOS:
 *   - Duplicata conferida pelo nome NORMALIZADO na mesma direção: "Salário" = "salario ".
 *     O UNIQUE do banco pega o caso de dois admins criando ao mesmo tempo (Spec 03, seção 9).
 */
final class CriarTipoLancamento
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(DadosTipoLancamento $dados, User $ator): TipoLancamento
    {
        $normalizado = TipoLancamento::normalizarNome($dados->nome);

        if ($this->existe($normalizado, $dados)) {
            throw self::erroDuplicado();
        }

        try {
            return DB::transaction(function () use ($dados, $normalizado, $ator): TipoLancamento {
                $tipo = TipoLancamento::create([
                    'nome' => trim($dados->nome),
                    'nome_normalizado' => $normalizado,
                    'direcao' => $dados->direcao,
                    'descricao' => $dados->descricao,
                    'ativo' => $dados->ativo,
                ]);

                $this->auditoria->executar('tipo_lancamento.criado', $tipo, $ator, [
                    'depois' => $tipo->only(['nome', 'direcao', 'descricao', 'ativo']),
                ]);

                return $tipo;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::erroDuplicado();
        }
    }

    private function existe(string $normalizado, DadosTipoLancamento $dados): bool
    {
        return TipoLancamento::query()
            ->where('nome_normalizado', $normalizado)
            ->where('direcao', $dados->direcao)
            ->exists();
    }

    public static function erroDuplicado(): ValidationException
    {
        return ValidationException::withMessages(['nome' => 'Já existe um tipo com esse nome nesta direção.']);
    }
}
