<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Funcionarios\AtualizarFuncionario;
use App\Actions\Funcionarios\CriarFuncionario;
use App\Actions\Funcionarios\ExcluirFuncionario;
use App\Http\Controllers\Controller;
use App\Http\Requests\Funcionarios\ListarFuncionariosRequest;
use App\Http\Requests\Funcionarios\SalvarFuncionarioRequest;
use App\Http\Resources\FuncionarioResource;
use App\Models\Funcionario;
use App\Models\User;
use App\Reports\LinhaDoTempoFuncionario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * O QUE É: endpoints REST de funcionários (`/api/v1/funcionarios`).
 * POR QUE EXISTE: Spec 02 seção 7. Controller fino: autoriza, chama a Action, devolve Resource.
 * QUEM USA: a SPA (telas de Funcionários, F2).
 * CONCEITOS:
 *   - [Laravel] Route model binding: `Funcionario $funcionario` no método faz o Laravel buscar
 *     pelo id da URL e devolver 404 sozinho se não existir.
 *   - [Laravel] Gate::authorize(): chama a Policy e devolve 403 se negar.
 *   - Criar/editar autorizam no FormRequest (antes da validação), para quem não pode receber 403
 *     e não uma lista de erros de campo.
 */
final class FuncionarioController extends Controller
{
    /** GET /funcionarios?nome=&cpf=&cargo=&centro_custo=&ativo= → 200 paginado. */
    public function index(ListarFuncionariosRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Funcionario::class);

        $funcionarios = Funcionario::query()
            ->filtrar($request->filtros())
            ->orderByDesc('ativo')
            ->orderBy('nome')
            ->paginate($request->porPagina())
            ->withQueryString();

        return FuncionarioResource::collection($funcionarios);
    }

    /** GET /funcionarios/{id} → 200 · 404. */
    public function show(Funcionario $funcionario): FuncionarioResource
    {
        Gate::authorize('view', $funcionario);

        return new FuncionarioResource($funcionario);
    }

    /** POST /funcionarios → 201 · 422 · 403. */
    public function store(SalvarFuncionarioRequest $request, CriarFuncionario $criar): JsonResponse
    {
        $funcionario = $criar->executar($request->paraDados(), $this->usuario($request));

        return (new FuncionarioResource($funcionario))->response()->setStatusCode(201);
    }

    /** PATCH /funcionarios/{id} → 200 · 422 · 403. */
    public function update(SalvarFuncionarioRequest $request, Funcionario $funcionario, AtualizarFuncionario $atualizar): FuncionarioResource
    {
        return new FuncionarioResource($atualizar->executar($funcionario, $request->paraDados(), $this->usuario($request)));
    }

    /** DELETE /funcionarios/{id} → 204 · 409 com vínculos · 403. */
    public function destroy(Request $request, Funcionario $funcionario, ExcluirFuncionario $excluir): Response
    {
        Gate::authorize('delete', $funcionario);

        $excluir->executar($funcionario, $this->usuario($request));

        return response()->noContent();
    }

    /** GET /funcionarios/{id}/linha-do-tempo?de=&ate= → lançamentos aprovados com a parte dele. */
    public function linhaDoTempo(Request $request, Funcionario $funcionario, LinhaDoTempoFuncionario $relatorio): JsonResponse
    {
        Gate::authorize('view', $funcionario);

        $periodo = $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
        ]);

        $de = isset($periodo['de']) && is_string($periodo['de']) ? $periodo['de'] : null;
        $ate = isset($periodo['ate']) && is_string($periodo['ate']) ? $periodo['ate'] : null;

        return response()->json(['data' => $relatorio->executar($funcionario, $de, $ate)]);
    }

    private function usuario(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
