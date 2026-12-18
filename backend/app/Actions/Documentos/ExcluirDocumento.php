<?php

declare(strict_types=1);

namespace App\Actions\Documentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\DirecaoLancamento;
use App\Exceptions\ConflitoException;
use App\Models\Documento;
use App\Models\Lancamento;
use App\Models\PeriodoFechado;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * O QUE É: apaga um comprovante e os arquivos dele no disco.
 * POR QUE EXISTE: a pessoa tira um anexo errado de um gasto ou retorno. O lançamento fica.
 *   Sem vínculo, não há o que desanexar. [Invariante I7] mês fechado não perde o comprovante.
 * QUEM USA: DocumentoController::destroy. Nenhuma tool MCP chama isto ([Invariante I2]).
 * CONCEITOS:
 *   - O arquivo sai do disco só depois que a linha some no banco. Se a transação falhar, o
 *     arquivo continua (o registro ainda aponta para ele).
 *   - A auditoria não leva `texto_extraido` nem valor: isso é conteúdo do documento.
 * VEJA TAMBÉM: docs/specs/05-documentos-upload-e-normalizacao.md (RN-17), ADR 11.
 */
final class ExcluirDocumento
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function executar(Documento $documento, User $ator): void
    {
        $caminhos = DB::transaction(function () use ($documento, $ator): array {
            $atual = Documento::query()->with('paginasGeradas')->whereKey($documento->id)->lockForUpdate()->firstOrFail();
            $lancamento = $atual->lancamento()->lockForUpdate()->first();

            if (! $lancamento instanceof Lancamento || ! $this->eGastoOuRetorno($lancamento)) {
                throw new ConflitoException('Só é possível excluir um comprovante vinculado a um gasto ou retorno.');
            }

            if (PeriodoFechado::estaFechado($lancamento->data_competencia)) {
                throw new ConflitoException('O mês deste gasto ou retorno já está fechado. O comprovante não pode ser apagado.');
            }

            $caminhos = [$atual->storage_path];
            foreach ($atual->paginasGeradas as $pagina) {
                $caminhos[] = $pagina->storage_path;
            }

            $this->auditoria->executar('documento.excluido', $atual, $ator, [
                'antes' => [
                    'id' => $atual->id,
                    'nome_original' => $atual->nome_original,
                    'lancamento_id' => $atual->lancamento_id,
                    'status' => $atual->status->value,
                ],
            ]);

            $atual->delete();

            return $caminhos;
        });

        foreach ($caminhos as $caminho) {
            Storage::disk('local')->delete($caminho);
        }
    }

    private function eGastoOuRetorno(Lancamento $lancamento): bool
    {
        $lancamento->loadMissing('tipo');

        return in_array($lancamento->tipo->direcao, [DirecaoLancamento::Custo, DirecaoLancamento::Retorno], true);
    }
}
