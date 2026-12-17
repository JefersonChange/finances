<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Itens\AtualizarItem;
use App\Actions\Itens\CriarItem;
use App\Actions\Itens\ExcluirItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmarExclusaoDefinitivaRequest;
use App\Http\Requests\Itens\ListarItensRequest;
use App\Http\Requests\Itens\SalvarItemRequest;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use App\Models\User;
use App\Reports\LinhaDoTempoItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * O QUE É: endpoints REST de itens (`/api/v1/itens`).
 * POR QUE EXISTE: Spec 02 seção 7. Controller fino: autoriza, chama a Action, devolve Resource.
 * QUEM USA: a SPA (telas de Itens).
 * CONCEITOS:
 *   - [Laravel] Route model binding: `Item $item` no método faz o Laravel buscar pelo id da URL e
 *     devolver 404 sozinho se não existir.
 *   - [Laravel] Gate::authorize(): chama a Policy e devolve 403 se negar.
 *   - Criar/editar autorizam no FormRequest (antes da validação), para quem não pode receber 403
 *     e não uma lista de erros de campo.
 */
final class ItemController extends Controller
{
    /** GET /itens?nome=&ativo= → 200 paginado. */
    public function index(ListarItensRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Item::class);

        $itens = Item::query()
            ->with('grupo')
            ->filtrar($request->filtros())
            ->orderByDesc('ativo')
            ->orderBy('nome')
            ->paginate($request->porPagina())
            ->withQueryString();

        return ItemResource::collection($itens);
    }

    /** GET /itens/{id} → 200 · 404. */
    public function show(Item $item): ItemResource
    {
        Gate::authorize('view', $item);

        $item->load('grupo');

        return new ItemResource($item);
    }

    /** POST /itens → 201 · 422 · 403. */
    public function store(SalvarItemRequest $request, CriarItem $criar): JsonResponse
    {
        $item = $criar->executar($request->paraDados(), $this->usuario($request));
        $item->load('grupo');

        return (new ItemResource($item))->response()->setStatusCode(201);
    }

    /** PATCH /itens/{id} → 200 · 422 · 403. */
    public function update(SalvarItemRequest $request, Item $item, AtualizarItem $atualizar): ItemResource
    {
        $item = $atualizar->executar($item, $request->paraDados(), $this->usuario($request));
        $item->load('grupo');

        return new ItemResource($item);
    }

    /** DELETE /itens/{id} → 204 · 422 sem confirmação · 409 em mês fechado · 403. */
    public function destroy(ConfirmarExclusaoDefinitivaRequest $request, Item $item, ExcluirItem $excluir): Response
    {
        Gate::authorize('delete', $item);

        $excluir->executar($item, $this->usuario($request), $request->boolean('confirmado'));

        return response()->noContent();
    }

    /** GET /itens/{id}/linha-do-tempo?de=&ate= → lançamentos aprovados do item. */
    public function linhaDoTempo(Request $request, Item $item, LinhaDoTempoItem $relatorio): JsonResponse
    {
        Gate::authorize('view', $item);

        $periodo = $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
        ]);

        $de = isset($periodo['de']) && is_string($periodo['de']) ? $periodo['de'] : null;
        $ate = isset($periodo['ate']) && is_string($periodo['ate']) ? $periodo['ate'] : null;

        return response()->json(['data' => $relatorio->executar($item, $de, $ate)]);
    }

    private function usuario(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
