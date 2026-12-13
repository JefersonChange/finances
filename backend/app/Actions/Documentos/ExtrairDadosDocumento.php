<?php

declare(strict_types=1);

namespace App\Actions\Documentos;

use App\Enums\StatusDocumento;
use App\Extracao\ErroExtracao;
use App\Extracao\Extratores\PdfTextLayerExtractor;
use App\Extracao\OrquestradorExtracao;
use App\Models\Documento;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: roda a cascata de extração e leva o documento para a revisão (ou FALHA).
 * POR QUE EXISTE: Spec 06 (cascata) e Spec 05 RN-04 (duplicata pela chave de acesso).
 * QUEM USA: Job ExtrairDocumento (fila `extracao`).
 * CONCEITOS:
 *   - [Invariante I6] Chave de acesso já usada por OUTRO documento → FALHA DUPLICADO_CHAVE com o id
 *     do original (arquivo diferente, mesma nota: ex.: XML e PDF da mesma NF-e).
 *   - [Spec 05 RN-10] [Invariante I1] O texto extraído é só gravado. Nada aqui decide ação a partir
 *     dele, e o destino máximo é AGUARDANDO_REVISAO: quem aprova é uma pessoa.
 *   - [Spec 06 RN-08] `texto_extraido` = texto da vencedora; se ela não tem texto e é PDF, a camada
 *     de texto do PDF.
 */
final class ExtrairDadosDocumento
{
    public function __construct(
        private readonly OrquestradorExtracao $orquestrador,
        private readonly DocumentoStateMachine $maquina,
        private readonly PdfTextLayerExtractor $pdfTexto,
    ) {}

    public function executar(Documento $documento): void
    {
        if ($documento->status !== StatusDocumento::Extraindo) {
            return;
        }

        try {
            ['resultado' => $resultado, 'estrategias' => $estrategias] = $this->orquestrador->executar($documento);
        } catch (ErroExtracao $e) {
            $this->falhar($documento, $e->codigo, $e->getMessage());

            return;
        }

        $chave = $resultado->valor('chave_acesso');
        if ($chave !== null) {
            $original = Documento::query()->where('chave_acesso', $chave)->whereKeyNot($documento->id)->value('id');
            if (is_int($original)) {
                $this->falhar($documento, 'DUPLICADO_CHAVE', 'Esta nota já foi enviada em outro arquivo.', $original);

                return;
            }
        }

        $texto = $resultado->texto;
        if (($texto === null || $texto === '') && $documento->formato->value === 'PDF') {
            $texto = rescue(fn (): string => $this->pdfTexto->texto($documento), null, false);
        }

        try {
            DB::transaction(function () use ($documento, $resultado, $estrategias, $chave, $texto): void {
                $this->maquina->peloSistema($documento, StatusDocumento::AguardandoRevisao, [
                    'chave_acesso' => $chave,
                    'texto_extraido' => $texto,
                    'extracao' => ['versao' => 1, ...$resultado->paraArray(), 'estrategias' => $estrategias],
                    'erro' => null,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Corrida: outro documento gravou a mesma chave entre a consulta e o UPDATE.
            $original = Documento::query()->where('chave_acesso', $chave)->value('id');
            $this->falhar($documento, 'DUPLICADO_CHAVE', 'Esta nota já foi enviada em outro arquivo.', is_int($original) ? $original : null);
        }
    }

    private function falhar(Documento $documento, string $codigo, string $mensagem, ?int $originalId = null): void
    {
        $erro = ['codigo' => $codigo, 'mensagem' => $mensagem];
        if ($originalId !== null) {
            $erro['documento_id'] = $originalId;
        }
        $this->maquina->peloSistema($documento, StatusDocumento::Falha, ['erro' => $erro]);
    }
}
