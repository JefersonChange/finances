<?php

declare(strict_types=1);

namespace App\Actions\Grupos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Actions\Itens\ExcluirItem;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: exclui um grupo e, se a pessoa confirmou, também os itens dele (e os lançamentos).
 * POR QUE EXISTE: Spec 16 RN-07. A exclusão é definitiva. Cada item passa por ExcluirItem, que
 *   recusa mês fechado ([Invariante I7]).
 * QUEM USA: GrupoController::destroy. O MCP não chama isto ([Invariante I2]).
 */
final class ExcluirGrupo
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly ExcluirItem $excluirItem,
    ) {}

    public function executar(Grupo $grupo, User $ator, bool $confirmado): void
    {
        if (! $confirmado) {
            throw ValidationException::withMessages([
                'confirmado' => 'Marque que entendeu: a exclusão é definitiva e esses dados não voltam.',
            ]);
        }

        $arquivos = DB::transaction(function () use ($grupo, $ator, $confirmado): array {
            $atual = Grupo::query()->whereKey($grupo->id)->lockForUpdate()->firstOrFail();
            $itens = $atual->itens()->lockForUpdate()->get();

            $this->auditoria->executar('grupo.excluido', $atual, $ator, [
                'antes' => ['nome' => $atual->nome, 'cor' => $atual->cor],
                'itens' => $itens->count(),
            ]);

            $caminhos = [];
            foreach ($itens as $item) {
                $caminhos = [...$caminhos, ...$this->excluirItem->executar($item, $ator, $confirmado)];
            }

            $atual->delete();

            return $caminhos;
        });

        foreach ($arquivos as $caminho) {
            Storage::disk('local')->delete($caminho);
        }
    }
}
