<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Periodos\FecharPeriodo;
use App\Actions\Periodos\ListarPendenciasDoMes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Periodos\FecharPeriodoRequest;
use App\Http\Resources\PeriodoFechadoResource;
use App\Models\PeriodoFechado;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use LogicException;

/**
 * O QUE É: listar meses fechados, ver as pendências de um mês e fechar um mês.
 * POR QUE EXISTE: [Spec 10 seção 7, RN-12]. A regra está em FecharPeriodo; aqui só HTTP.
 * QUEM USA: tela de Relatórios (selo "Fechado", botão "Fechar mês" e o modal de confirmação).
 * VEJA TAMBÉM: app/Actions/Periodos/.
 */
final class PeriodoFechadoController extends Controller
{
    /** GET /periodos-fechados → todos os meses fechados (mais recente primeiro). */
    public function index(): AnonymousResourceCollection
    {
        return PeriodoFechadoResource::collection(PeriodoFechado::query()->orderByDesc('competencia')->get());
    }

    /** GET /periodos-fechados/pendencias?competencia=AAAA-MM → o que impede o fechamento. */
    public function pendencias(FecharPeriodoRequest $request, ListarPendenciasDoMes $pendencias): JsonResponse
    {
        return response()->json(['data' => $pendencias->executar($request->competencia())]);
    }

    /** POST /periodos-fechados {competencia} → 201 · 403 · 409 · 422. */
    public function store(FecharPeriodoRequest $request, FecharPeriodo $fechar): JsonResponse
    {
        $usuario = $request->user();
        if (! $usuario instanceof User) {
            throw new LogicException('Rota protegida por auth:sanctum.');
        }

        $periodo = $fechar->executar($request->competencia(), $usuario);

        return (new PeriodoFechadoResource($periodo))->response()->setStatusCode(201);
    }
}
