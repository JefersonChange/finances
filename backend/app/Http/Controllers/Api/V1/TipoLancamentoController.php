<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\TiposLancamento\AtualizarTipoLancamento;
use App\Actions\TiposLancamento\CriarTipoLancamento;
use App\Actions\TiposLancamento\ExcluirTipoLancamento;
use App\Enums\DirecaoLancamento;
use App\Http\Controllers\Controller;
use App\Http\Requests\TiposLancamento\SalvarTipoLancamentoRequest;
use App\Http\Resources\TipoLancamentoResource;
use App\Models\TipoLancamento;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * O QUE É: endpoints REST de tipos de lançamento (`/api/v1/tipos-lancamento`).
 * POR QUE EXISTE: Spec 03 seção 7.
 * QUEM USA: a SPA (tela de Tipos e formulário de lançamento, F2).
 * CONCEITOS:
 *   - A lista não é paginada: são poucas dezenas de tipos, e o formulário de lançamento precisa
 *     de todos para montar o seletor agrupado por direção.
 */
final class TipoLancamentoController extends Controller
{
    /** GET /tipos-lancamento?direcao=&ativo= → 200. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', TipoLancamento::class);

        $request->validate([
            'direcao' => ['nullable', Rule::in(DirecaoLancamento::valores())],
            'ativo' => ['nullable', 'boolean'],
        ]);

        $tipos = TipoLancamento::query()
            ->when($request->filled('direcao'), fn ($q) => $q->where('direcao', $request->string('direcao')->toString()))
            ->when($request->filled('ativo'), fn ($q) => $q->where('ativo', $request->boolean('ativo')))
            ->orderBy('direcao')
            ->orderBy('nome')
            ->get();

        return TipoLancamentoResource::collection($tipos);
    }

    /** GET /tipos-lancamento/{id} → 200 · 404. */
    public function show(TipoLancamento $tipo): TipoLancamentoResource
    {
        Gate::authorize('view', $tipo);

        return new TipoLancamentoResource($tipo);
    }

    /** POST /tipos-lancamento → 201 · 422 · 403. */
    public function store(SalvarTipoLancamentoRequest $request, CriarTipoLancamento $criar): JsonResponse
    {
        $tipo = $criar->executar($request->paraDados(), $this->usuario($request));

        return (new TipoLancamentoResource($tipo))->response()->setStatusCode(201);
    }

    /** PATCH /tipos-lancamento/{id} → 200 · 409 (direção com lançamentos) · 422 · 403. */
    public function update(SalvarTipoLancamentoRequest $request, TipoLancamento $tipo, AtualizarTipoLancamento $atualizar): TipoLancamentoResource
    {
        return new TipoLancamentoResource($atualizar->executar($tipo, $request->paraDados(), $this->usuario($request)));
    }

    /** DELETE /tipos-lancamento/{id} → 204 · 409 (em uso) · 403. */
    public function destroy(Request $request, TipoLancamento $tipo, ExcluirTipoLancamento $excluir): Response
    {
        Gate::authorize('delete', $tipo);

        $excluir->executar($tipo, $this->usuario($request));

        return response()->noContent();
    }

    private function usuario(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
