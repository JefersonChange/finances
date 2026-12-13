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
 * O QUE É: cadastra um funcionário.
 * POR QUE EXISTE: Spec 02 RN-01 a RN-04 e RN-09.
 * QUEM USA: FuncionarioController::store, DatabaseSeeder.
 * CONCEITOS:
 *   - O CPF é normalizado ANTES de cifrar e de gerar o hash (RN-02). Sem isso, "123.456.789-09"
 *     e "12345678909" gerariam hashes diferentes e o UNIQUE não pegaria a duplicata.
 *   - Duplicata é conferida duas vezes: uma consulta antes (mensagem amigável) e o UNIQUE do
 *     banco (pega dois cadastros simultâneos que passaram juntos pela consulta).
 * VEJA TAMBÉM: app/Support/Cpf.php, docs/specs/02-funcionarios.md.
 */
final class CriarFuncionario
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(DadosFuncionario $dados, User $ator): Funcionario
    {
        $cpf = Cpf::normalizar($dados->cpf);

        if (! Cpf::valido($cpf)) {
            throw ValidationException::withMessages(['cpf' => 'Informe um CPF válido.']);
        }

        $hash = Cpf::hash($cpf);

        if (Funcionario::query()->where('cpf_hash', $hash)->exists()) {
            throw ValidationException::withMessages(['cpf' => 'CPF já cadastrado.']);
        }

        try {
            return DB::transaction(function () use ($dados, $cpf, $hash, $ator): Funcionario {
                $funcionario = Funcionario::create([
                    'nome' => trim($dados->nome),
                    'cpf' => $cpf,
                    'cpf_hash' => $hash,
                    'cargo' => trim($dados->cargo),
                    'centro_custo' => $dados->centroCusto,
                    'admitido_em' => $dados->admitidoEm,
                    'desligado_em' => $dados->desligadoEm,
                    // [Spec 02 RN-09] Quem já tem data de desligamento nasce inativo.
                    'ativo' => $dados->desligadoEm === null && $dados->ativo,
                ]);

                // [Spec 02 RN-08] Sem CPF na auditoria: só os campos não sensíveis.
                $this->auditoria->executar('funcionario.criado', $funcionario, $ator, [
                    'depois' => $funcionario->dadosAuditaveis(),
                ]);

                return $funcionario;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['cpf' => 'CPF já cadastrado.']);
        }
    }
}
