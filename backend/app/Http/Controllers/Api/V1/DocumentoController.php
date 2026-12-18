<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Documentos\EnviarDocumento;
use App\Actions\Documentos\ExcluirDocumento;
use App\Actions\Documentos\ReabrirDocumento;
use App\Actions\Documentos\ReprocessarDocumento;
use App\Enums\StatusDocumento;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documentos\EnviarDocumentoRequest;
use App\Http\Requests\Documentos\RejeitarDocumentoRequest;
use App\Http\Resources\DocumentoResource;
use App\Models\Documento;
use App\Models\DocumentoPagina;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * O QUE É: endpoints de documentos: enviar, listar, status (polling), detalhe, arquivo (URL
 *   assinada), reprocessar, reabrir e excluir (Spec 05 seção 7, RN-17).
 * POR QUE EXISTE: controller fino: valida (FormRequest), autoriza (Policy), chama a Action e
 *   devolve o Resource. Nenhuma regra de negócio aqui (CLAUDE.md).
 */
final class DocumentoController extends Controller
{
    /** GET /documentos?status=&page= → lista paginada (sem extração). */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Documento::class);
        $filtros = $request->validate([
            'status' => ['nullable', Rule::in(StatusDocumento::valores())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $documentos = Documento::query()
            ->with(['remetente', 'revisor', 'lancamento.tipo'])
            ->when(isset($filtros['status']), fn ($q) => $q->where('status', $filtros['status']))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return DocumentoResource::collection($documentos);
    }

    /** POST /documentos (multipart) → 201 · 409 · 422. Cadastro: comprovante antes do lançamento. [ADR 11] */
    public function store(EnviarDocumentoRequest $request, EnviarDocumento $enviar): JsonResponse
    {
        Gate::authorize('create', Documento::class);
        $arquivo = $request->file('arquivo');
        abort_unless($arquivo instanceof UploadedFile, 422);
        $documento = $enviar->executar($arquivo, $this->usuario($request));

        return (new DocumentoResource($documento->load(['remetente'])))->response()->setStatusCode(201);
    }

    /** POST /lancamentos/{lancamento}/documentos → 201 · 409 · 422. Anexo em rascunho já existente. */
    public function storeNoLancamento(EnviarDocumentoRequest $request, Lancamento $lancamento, EnviarDocumento $enviar): JsonResponse
    {
        Gate::authorize('update', $lancamento);
        $arquivo = $request->file('arquivo');
        abort_unless($arquivo instanceof UploadedFile, 422);
        $documento = $enviar->executar($arquivo, $this->usuario($request), $lancamento);

        return (new DocumentoResource($documento->load(['remetente', 'lancamento.tipo'])))->response()->setStatusCode(201);
    }

    /** GET /documentos/status?ids=1,2,3 → resposta leve para o polling da fila. */
    public function status(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Documento::class);
        $request->validate(['ids' => ['required', 'string', 'regex:/^\d+(,\d+){0,99}$/']]);
        $ids = array_map('intval', explode(',', $request->string('ids')->toString()));

        $linhas = Documento::query()->with('revisor')->whereIn('id', $ids)->get()->map(fn (Documento $d): array => [
            'id' => $d->id,
            'status' => $d->status->value,
            'version' => $d->version,
            'erro' => $d->erro,
            'revisando_por' => $d->revisando_por !== null && $d->revisando_desde?->greaterThan(now()->subMinutes(15))
                ? $d->revisor?->name
                : null,
        ]);

        return response()->json(['data' => $linhas->values()]);
    }

    /** GET /documentos/{id} → detalhe com páginas e URLs assinadas (admin/revisor). */
    public function show(Documento $documento): DocumentoResource
    {
        Gate::authorize('view', $documento);

        return (new DocumentoResource($documento->load([
            'remetente',
            'revisor',
            'paginasGeradas',
            'lancamento.tipo',
        ])))->comDetalhe();
    }

    /**
     * GET /documentos/{id}/arquivo/{pagina} (assinada, 5 min). pagina 0 = arquivo original.
     * [Spec 05 RN-05] Exige sessão E assinatura válida E Policy (consulta → 403).
     */
    public function arquivo(Documento $documento, int $pagina): StreamedResponse
    {
        Gate::authorize('verArquivo', $documento);

        $caminho = $pagina === 0
            ? $documento->storage_path
            : DocumentoPagina::query()->where('documento_id', $documento->id)->where('numero', $pagina)->value('storage_path');
        abort_unless(is_string($caminho) && Storage::disk('local')->exists($caminho), 404);

        return Storage::disk('local')->response($caminho, null, [
            // O navegador não guarda o arquivo em cache compartilhado (dados pessoais).
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** POST /documentos/{id}/reprocessar → 202 · 409. */
    public function reprocessar(Request $request, Documento $documento, ReprocessarDocumento $reprocessar): JsonResponse
    {
        Gate::authorize('reprocessar', $documento);
        $documento = $reprocessar->executar($documento, $this->usuario($request));

        return (new DocumentoResource($documento->load('remetente')))->response()->setStatusCode(202);
    }

    /** DELETE /documentos/{id} → 204 · 403 · 409. Só anexo de gasto ou retorno (Spec 05 RN-17). */
    public function destroy(Request $request, Documento $documento, ExcluirDocumento $excluir): Response
    {
        Gate::authorize('delete', $documento);
        $excluir->executar($documento, $this->usuario($request));

        return response()->noContent();
    }

    /** POST /documentos/{id}/reabrir {motivo} (admin) → 200 · 403 · 409. */
    public function reabrir(RejeitarDocumentoRequest $request, Documento $documento, ReabrirDocumento $reabrir): DocumentoResource
    {
        $documento = $reabrir->executar($documento, $this->usuario($request), $request->string('motivo')->toString());

        return new DocumentoResource($documento->load('remetente'));
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
