<?php

declare(strict_types=1);

namespace App\Actions\Itens;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Exceptions\ConflitoException;
use App\Models\Documento;
use App\Models\Item;
use App\Models\Lancamento;
use App\Models\PeriodoFechado;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: exclui um item e, se a pessoa confirmou, também os lançamentos e comprovantes dele.
 * POR QUE EXISTE: Spec 02 RN-04. A exclusão é definitiva. [Invariante I7] lançamento de mês
 *   fechado não some: o trigger do banco também recusaria o DELETE.
 * QUEM USA: ItemController::destroy, ExcluirGrupo (em cascata pelos itens do grupo).
 * CONCEITOS:
 *   - A FK `lancamentos.item_id` continua RESTRICT (I3): esta Action apaga os filhos ANTES do item.
 *   - O MCP não chama isto ([Invariante I2]).
 * VEJA TAMBÉM: docs/specs/02-itens.md.
 */
final class ExcluirItem
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /**
     * @return list<string> caminhos de arquivo para apagar depois da transação mais externa
     */
    public function executar(Item $item, User $ator, bool $confirmado): array
    {
        if (! $confirmado) {
            throw ValidationException::withMessages([
                'confirmado' => 'Marque que entendeu: a exclusão é definitiva e esses dados não voltam.',
            ]);
        }

        $caminhos = DB::transaction(function () use ($item, $ator): array {
            $atual = Item::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            /** @var Collection<int, int> $ids */
            $ids = $atual->lancamentos()->pluck('id');

            $this->recusarMesFechado($atual);
            $this->recusarAjusteDeOutroItem($atual, $ids);

            $arquivos = $this->caminhosDosArquivos($ids);

            $this->auditoria->executar('item.excluido', $atual, $ator, [
                'antes' => $atual->dadosAuditaveis(),
                'lancamentos' => $ids->count(),
                'documentos' => Documento::query()->whereIn('lancamento_id', $ids)->count(),
            ]);

            Documento::query()->whereIn('lancamento_id', $ids)->delete();
            Lancamento::query()->where('item_id', $atual->id)->update(['ajusta_lancamento_id' => null]);
            Lancamento::query()->where('item_id', $atual->id)->delete();
            $atual->delete();

            return $arquivos;
        });

        if (DB::transactionLevel() === 0) {
            foreach ($caminhos as $caminho) {
                Storage::disk('local')->delete($caminho);
            }

            return [];
        }

        return $caminhos;
    }

    private function recusarMesFechado(Item $item): void
    {
        $meses = $item->lancamentos()
            ->get(['data_competencia'])
            ->map(fn (Lancamento $l): string => $l->data_competencia->startOfMonth()->toDateString())
            ->unique()
            ->values();

        if ($meses->isEmpty()) {
            return;
        }

        if (PeriodoFechado::query()->whereIn('competencia', $meses)->exists()) {
            throw new ConflitoException(
                'Este item tem lançamento em mês já fechado. Esse passado não pode ser apagado; desative o item.',
            );
        }
    }

    /** @param  Collection<int, int>  $ids */
    private function recusarAjusteDeOutroItem(Item $item, $ids): void
    {
        if ($ids->isEmpty()) {
            return;
        }

        $deOutro = Lancamento::query()
            ->whereIn('ajusta_lancamento_id', $ids)
            ->where('item_id', '!=', $item->id)
            ->exists();

        if ($deOutro) {
            throw new ConflitoException(
                'Há um ajuste de outro item apontando para um lançamento deste. Apague ou refaça esse ajuste antes.',
            );
        }
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return list<string>
     */
    private function caminhosDosArquivos($ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }

        $documentos = Documento::query()
            ->with('paginasGeradas')
            ->whereIn('lancamento_id', $ids)
            ->get();

        $caminhos = [];
        foreach ($documentos as $documento) {
            $caminhos[] = $documento->storage_path;
            foreach ($documento->paginasGeradas as $pagina) {
                $caminhos[] = $pagina->storage_path;
            }
        }

        return $caminhos;
    }
}
