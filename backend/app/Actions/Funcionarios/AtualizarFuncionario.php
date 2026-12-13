<?php

declare(strict_types=1);

namespace App\Actions\Funcionarios;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosFuncionario;
use App\Models\Funcionario;
use App\Models\User;
use App\Support\Cpf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: edita um funcionário.
 * POR QUE EXISTE: Spec 02 RN-01 a RN-04 e RN-09.
 * QUEM USA: FuncionarioController::update.
 * CONCEITOS:
 *   - [Spec 02 RN-09] Preencher `desligado_em` desativa o funcionário. A segunda parte da regra
 *     (encerrar as recorrências dele) chega na F5, junto com a tabela de recorrências (Spec 09).
 * VEJA TAMBÉM: CriarFuncionario, docs/specs/02-funcionarios.md.
 */
final class AtualizarFuncionario
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Funcionario $funcionario, DadosFuncionario $dados, User $ator): Funcionario
    {
        $cpf = Cpf::normalizar($dados->cpf);

        if (! Cpf::valido($cpf)) {
            throw ValidationException::withMessages(['cpf' => 'Informe um CPF válido.']);
        }

        $hash = Cpf::hash($cpf);

        $duplicado = Funcionario::query()
            ->where('cpf_hash', $hash)
            ->whereKeyNot($funcionario->id)
            ->exists();

        if ($duplicado) {
            throw ValidationException::withMessages(['cpf' => 'CPF já cadastrado.']);
        }

        try {
            return DB::transaction(function () use ($funcionario, $dados, $cpf, $hash, $ator): Funcionario {
                $antes = $funcionario->dadosAuditaveis();
                $cpfMudou = $funcionario->cpf_hash !== $hash;

                $funcionario->fill([
                    'nome' => trim($dados->nome),
                    'cpf' => $cpf,
                    'cpf_hash' => $hash,
                    'cargo' => trim($dados->cargo),
                    'centro_custo' => $dados->centroCusto,
                    'admitido_em' => $dados->admitidoEm,
                    'desligado_em' => $dados->desligadoEm,
                    'ativo' => $dados->desligadoEm === null && $dados->ativo,
                ])->save();

                $this->auditoria->executar('funcionario.atualizado', $funcionario, $ator, [
                    'antes' => $antes,
                    'depois' => $funcionario->dadosAuditaveis(),
                    // O fato de o CPF ter mudado é auditável; o CPF em si, não (RN-08).
                    'cpf_alterado' => $cpfMudou,
                ]);

                return $funcionario;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['cpf' => 'CPF já cadastrado.']);
        }
    }
}
