<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auditoria\ListarAuditoriaRequest;
use App\Http\Resources\AuditoriaResource;
use App\Models\Auditoria;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * O QUE É: leitura da trilha de auditoria (`GET /api/v1/auditoria`, só admin).
 * POR QUE EXISTE: Spec 01 RN-09 e RN-10. Só leitura: não há rota para editar ou apagar.
 * QUEM USA: a SPA (tela de Auditoria, F2).
 */
final class AuditoriaController extends Controller
{
    public function index(ListarAuditoriaRequest $request): AnonymousResourceCollection
    {
        $registros = Auditoria::query()
            ->with('causer')
            ->when($request->filled('causer'), fn ($q) => $q->where('causer_type', 'usuario')->where('causer_id', $request->integer('causer')))
            ->when($request->filled('acao'), fn ($q) => $q->where('event', $request->string('acao')->toString()))
            ->when($request->filled('alvo_tipo'), fn ($q) => $q->where('subject_type', $request->string('alvo_tipo')->toString()))
            ->when($request->filled('de'), fn ($q) => $q->where('created_at', '>=', $request->string('de')->toString()))
            // `ate` inclui o dia inteiro: < dia seguinte.
            ->when($request->filled('ate'), fn ($q) => $q->where('created_at', '<', now()->parse($request->string('ate')->toString())->addDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->porPagina())
            ->withQueryString();

        return AuditoriaResource::collection($registros);
    }
}
