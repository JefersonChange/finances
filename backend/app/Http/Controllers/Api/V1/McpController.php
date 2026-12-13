<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mcp\ListarLacunasMcpRequest;
use App\Http\Resources\LacunaMcpResource;
use App\Mcp\UsuarioMcp;
use App\Models\McpLacuna;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Config;

/**
 * O QUE É: a API da tela de Configurações MCP: o status do servidor e a lista de lacunas.
 * POR QUE EXISTE: [Spec 12, seções 7 e 8] mostrar se o MCP está ligado, em nome de quem age e se há
 *   token, e listar as perguntas que o modelo não conseguiu responder.
 * QUEM USA: frontend, src/views/configuracoes/ConfiguracoesMcpView.vue.
 * CONCEITOS:
 *   - `status` nunca devolve o hash do token nem o token: só `token_configurado: true/false`.
 *   - `url` vem do APP_URL: é o endereço que a pessoa cola no cliente MCP (a porta pode mudar).
 *   - Não há rota para gerar token pela tela (Q12.4): isso é feito na máquina, por `make mcp-token`.
 * VEJA TAMBÉM: app/Mcp/UsuarioMcp.php, docs/specs/12-servidor-mcp.md.
 */
final class McpController extends Controller
{
    /** GET /mcp/status → qualquer usuário logado (a tela mostra para todos os papéis). */
    public function status(UsuarioMcp $usuarioMcp): JsonResponse
    {
        $usuario = $usuarioMcp->usuario();
        $tokenConfigurado = $usuarioMcp->tokenConfigurado();

        return response()->json(['data' => [
            'ativo' => $usuario !== null && $tokenConfigurado,
            'usuario' => $usuario === null ? null : [
                'id' => $usuario->id,
                'name' => $usuario->name,
                'papel' => $usuario->papel->value,
            ],
            'token_configurado' => $tokenConfigurado,
            'url' => rtrim(Config::string('app.url'), '/').'/mcp',
        ]]);
    }

    /** GET /mcp/lacunas?de=&ate= → só admin (ListarLacunasMcpRequest). */
    public function lacunas(ListarLacunasMcpRequest $request): AnonymousResourceCollection
    {
        $lacunas = McpLacuna::query()
            ->with('usuario')
            ->when($request->filled('de'), fn ($q) => $q->where('criado_em', '>=', $request->string('de')->toString()))
            // `ate` inclui o dia inteiro: < dia seguinte.
            ->when($request->filled('ate'), fn ($q) => $q->where('criado_em', '<', now()->parse($request->string('ate')->toString())->addDay()))
            ->orderByDesc('criado_em')
            ->orderByDesc('id')
            ->paginate($request->porPagina())
            ->withQueryString();

        return LacunaMcpResource::collection($lacunas);
    }
}
