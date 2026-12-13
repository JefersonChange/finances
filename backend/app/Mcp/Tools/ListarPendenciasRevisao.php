<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\StatusDocumento;
use App\Enums\StatusLancamento;
use App\Mcp\Resources\McpLancamentoResource;
use App\Models\Documento;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * O QUE É: tool `listar_pendencias_revisao`: comprovantes ainda não resolvidos e rascunhos de
 *   lançamento esperando um humano.
 * POR QUE EXISTE: [Spec 12 RN-04] responder "o que falta revisar?". O MCP só LISTA: quem aprova ou
 *   rejeita é uma pessoa, na tela (Invariante I2).
 * QUEM USA: FinancesServer.
 * CONCEITOS:
 *   - Documento pendente = qualquer status antes do fim (recebido, processando, aguardando revisão)
 *     e também FALHA (precisa de alguém reprocessar ou rejeitar).
 *   - [Spec 11 RN-08] Do documento sai só id, status e quando foi enviado: nada do conteúdo, do nome
 *     do arquivo nem do texto extraído.
 *   - Até 50 de cada, os mais antigos primeiro (fila); os totais dizem se há mais.
 * VEJA TAMBÉM: app/Mcp/Resources/McpLancamentoResource.php (formato `resumido`).
 */
#[Name('listar_pendencias_revisao')]
#[Title('Pendências de revisão')]
#[Description('Lista o que espera revisão humana: comprovantes (documentos) ainda não resolvidos e rascunhos de lançamento. Mostra até 50 de cada, os mais antigos primeiro, e o total. Esta ferramenta não aprova nem rejeita nada.')]
#[IsReadOnly]
final class ListarPendenciasRevisao extends FerramentaMcp
{
    /** Status de documento que ainda pedem ação de alguém. */
    private const array STATUS_DOCUMENTO_PENDENTE = [
        StatusDocumento::Recebido,
        StatusDocumento::Normalizando,
        StatusDocumento::Extraindo,
        StatusDocumento::AguardandoRevisao,
        StatusDocumento::Falha,
    ];

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function executar(Request $request, User $usuario): array
    {
        Gate::forUser($usuario)->authorize('viewAny', Documento::class);
        Gate::forUser($usuario)->authorize('viewAny', Lancamento::class);

        $documentos = Documento::query()->whereIn('status', self::STATUS_DOCUMENTO_PENDENTE);
        $rascunhos = Lancamento::query()->where('status', StatusLancamento::Rascunho);

        return [
            'documentos' => $documentos->clone()->orderBy('created_at')->orderBy('id')->limit(self::POR_PAGINA)->get()
                ->map(fn (Documento $d): array => [
                    'id' => $d->id,
                    'status' => $d->status->value,
                    'enviado_em' => $d->created_at?->toIso8601String(),
                ])->values()->all(),
            'total_documentos' => $documentos->count(),
            'rascunhos' => $rascunhos->clone()->orderBy('created_at')->orderBy('id')->limit(self::POR_PAGINA)->get()
                ->map(fn (Lancamento $l): array => McpLancamentoResource::resumido($l))->values()->all(),
            'total_rascunhos' => $rascunhos->count(),
        ];
    }
}
