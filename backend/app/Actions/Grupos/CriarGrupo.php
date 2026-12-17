<?php

declare(strict_types=1);

namespace App\Actions\Grupos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosGrupo;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: cadastra um grupo (Educação, Moradia...).
 * POR QUE EXISTE: Spec 16 RN-03 e RN-04. O seed de desenvolvimento usa esta Action, para a regra
 *   de nome e de cor não ficar duplicada num INSERT solto.
 * QUEM USA: DatabaseSeeder.
 * VEJA TAMBÉM: docs/specs/16-grupos.md.
 */
final class CriarGrupo
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(DadosGrupo $dados, User $ator): Grupo
    {
        $normalizado = Grupo::normalizarNome($dados->nome);
        $cor = self::cor($dados->cor);

        if (Grupo::query()->where('nome_normalizado', $normalizado)->exists()) {
            throw self::duplicado();
        }

        try {
            return DB::transaction(function () use ($dados, $normalizado, $cor, $ator): Grupo {
                $grupo = Grupo::create([
                    'nome' => trim($dados->nome),
                    'nome_normalizado' => $normalizado,
                    'cor' => $cor,
                ]);

                $this->auditoria->executar('grupo.criado', $grupo, $ator, [
                    'depois' => ['nome' => $grupo->nome, 'cor' => $grupo->cor],
                ]);

                return $grupo;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::duplicado();
        }
    }

    public static function duplicado(): ValidationException
    {
        return ValidationException::withMessages(['nome' => 'Já existe um grupo com esse nome.']);
    }

    /** [Spec 16 RN-04] A cor que entra no banco já está em maiúsculas, do jeito que o CHECK exige. */
    public static function cor(string $cor): string
    {
        $normalizada = Grupo::normalizarCor($cor);

        if ($normalizada === null) {
            throw ValidationException::withMessages([
                'cor' => 'Use uma cor hexadecimal, como #1D4ED8.',
            ]);
        }

        return $normalizada;
    }
}
