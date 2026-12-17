<?php

declare(strict_types=1);

namespace App\Actions\Grupos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Data\DadosGrupo;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: muda o nome e a cor de um grupo que já existe.
 * POR QUE EXISTE: Spec 16 RN-03 e RN-04. A tela de grupos envia os dois campos juntos.
 * QUEM USA: GrupoController::update.
 * VEJA TAMBÉM: docs/specs/16-grupos.md.
 */
final class AtualizarGrupo
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Grupo $grupo, DadosGrupo $dados, User $ator): Grupo
    {
        $normalizado = Grupo::normalizarNome($dados->nome);
        $cor = CriarGrupo::cor($dados->cor);

        $duplicado = Grupo::query()
            ->where('nome_normalizado', $normalizado)
            ->whereKeyNot($grupo->id)
            ->exists();

        if ($duplicado) {
            throw CriarGrupo::duplicado();
        }

        try {
            return DB::transaction(function () use ($grupo, $dados, $normalizado, $cor, $ator): Grupo {
                $antes = ['nome' => $grupo->nome, 'cor' => $grupo->cor];

                $grupo->fill([
                    'nome' => trim($dados->nome),
                    'nome_normalizado' => $normalizado,
                    'cor' => $cor,
                ])->save();

                $this->auditoria->executar('grupo.atualizado', $grupo, $ator, [
                    'antes' => $antes,
                    'depois' => ['nome' => $grupo->nome, 'cor' => $grupo->cor],
                ]);

                return $grupo;
            });
        } catch (UniqueConstraintViolationException) {
            throw CriarGrupo::duplicado();
        }
    }
}
