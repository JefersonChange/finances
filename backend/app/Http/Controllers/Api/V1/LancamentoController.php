<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Lancamentos\AprovarLancamento;
use App\Actions\Lancamentos\AprovarLancamentosEmLote;
use App\Actions\Lancamentos\AtualizarRascunhoLancamento;
use App\Actions\Lancamentos\CriarAjusteLancamento;
use App\Actions\Lancamentos\CriarRascunhoLancamento;
use App\Actions\Lancamentos\DesaprovarLancamento;
use App\Actions\Lancamentos\ExcluirRascunhoLancamento;
use App\Actions\Lancamentos\RejeitarLancamento;
use App\Enums\OrigemLancamento;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lancamentos\AjustarLancamentoRequest;
use App\Http\Requests\Lancamentos\AprovarLoteRequest;
use App\Http\Requests\Lancamentos\ListarLancamentosRequest;
use App\Http\Requests\Lancamentos\MotivoRequest;
use App\Http\Requests\Lancamentos\SalvarLancamentoRequest;
use App\Http\Resources\LancamentoResource;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * O QUE É: endpoints REST de lançamentos (`/api/v1/lancamentos`).
 * POR QUE EXISTE: Spec 04 seção 7. Cada transição de status tem sua própria rota (aprovar,
 *   rejeitar, desaprovar, ajustar): não existe `PATCH {status: "APROVADO"}`.
 * QUEM USA: a SPA (tela de Lançamentos, F2).
 * CONCEITOS:
 *   - Os Controllers NÃO decidem regra: 409 e 422 vêm das Actions (ConflitoException e
 *     ValidationException), que o Laravel transforma na resposta HTTP.
 *   - POST com `idempotency_key` repetida devolve 200 (já existia) em vez de 201 (RN-13).
 */
final class LancamentoController extends Controller
{
    /** Relações que o LancamentoResource mostra. Carregadas juntas para evitar N+1 consultas. */
    private const RELACOES = ['tipo', 'rateios.funcionario', 'partes', 'documentos'];

    /** GET /lancamentos (filtros da RN-16) → 200 paginado. */
    public function index(ListarLancamentosRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Lancamento::class);

        $lancamentos = Lancamento::query()
            ->filtrar($request->filtros())
            ->with(self::RELACOES)
            ->orderByDesc('data_competencia')
            ->orderByDesc('id')
            ->paginate($request->porPagina())
            ->withQueryString();

        return LancamentoResource::collection($lancamentos);
    }

    /** GET /lancamentos/{id} → 200 · 404. */
    public function show(Lancamento $lancamento): LancamentoResource
    {
        Gate::authorize('view', $lancamento);

        return $this->resource($lancamento);
    }

    /** POST /lancamentos → 201 · 200 (idempotente) · 409 · 422 · 403. */
    public function store(SalvarLancamentoRequest $request, CriarRascunhoLancamento $criar): JsonResponse
    {
        $lancamento = $criar->executar(
            $request->paraDados(),
            OrigemLancamento::Form,
            $this->usuario($request),
            documentoIds: $request->documentoIds(),
        );

        return $this->resource($lancamento)->response()->setStatusCode($lancamento->wasRecentlyCreated ? 201 : 200);
    }

    /** PATCH /lancamentos/{id} (só rascunho) → 200 · 409 · 422 · 403. */
    public function update(SalvarLancamentoRequest $request, Lancamento $lancamento, AtualizarRascunhoLancamento $atualizar): LancamentoResource
    {
        return $this->resource($atualizar->executar($lancamento, $request->paraDados(), $this->usuario($request)));
    }

    /** DELETE /lancamentos/{id} (só rascunho) → 204 · 409 · 403. */
    public function destroy(Request $request, Lancamento $lancamento, ExcluirRascunhoLancamento $excluir): Response
    {
        Gate::authorize('delete', $lancamento);

        $excluir->executar($lancamento, $this->usuario($request));

        return response()->noContent();
    }

    /** POST /lancamentos/{id}/aprovar → 200 · 409 · 422 (sem rateio / Σ ≠ 100) · 403. */
    public function aprovar(Request $request, Lancamento $lancamento, AprovarLancamento $aprovar): LancamentoResource
    {
        Gate::authorize('aprovar', $lancamento);

        return $this->resource($aprovar->executar($lancamento, $this->usuario($request)));
    }

    /** POST /lancamentos/{id}/rejeitar {motivo} → 200 · 409 · 422 · 403. */
    public function rejeitar(MotivoRequest $request, Lancamento $lancamento, RejeitarLancamento $rejeitar): LancamentoResource
    {
        return $this->resource($rejeitar->executar($lancamento, $this->usuario($request), $request->string('motivo')->toString()));
    }

    /** POST /lancamentos/{id}/desaprovar {motivo} (admin) → 200 · 403 · 409 · 422. */
    public function desaprovar(MotivoRequest $request, Lancamento $lancamento, DesaprovarLancamento $desaprovar): LancamentoResource
    {
        return $this->resource($desaprovar->executar($lancamento, $this->usuario($request), $request->string('motivo')->toString()));
    }

    /** POST /lancamentos/{id}/ajustar {valor_final, descricao, rateios?} → 201 · 409 · 422 · 403. */
    public function ajustar(AjustarLancamentoRequest $request, Lancamento $lancamento, CriarAjusteLancamento $ajustar): JsonResponse
    {
        $ajuste = $ajustar->executar(
            $lancamento,
            $request->valorFinal(),
            $request->string('descricao')->toString(),
            $request->rateios(),
            $this->usuario($request),
        );

        return $this->resource($ajuste)->response()->setStatusCode(201);
    }

    /** POST /lancamentos/aprovar-lote {ids} → 200 {aprovados, falhas}. */
    public function aprovarLote(AprovarLoteRequest $request, AprovarLancamentosEmLote $aprovarLote): JsonResponse
    {
        return response()->json(['data' => $aprovarLote->executar($request->ids(), $this->usuario($request))]);
    }

    private function resource(Lancamento $lancamento): LancamentoResource
    {
        return new LancamentoResource($lancamento->fresh(self::RELACOES) ?? $lancamento);
    }

    private function usuario(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
