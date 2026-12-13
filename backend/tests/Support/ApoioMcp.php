<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\FormatoDocumento;
use App\Enums\PapelUsuario;
use App\Enums\StatusDocumento;
use App\Models\Documento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Testing\TestResponse;

/**
 * O QUE É: atalhos dos testes do MCP.
 * POR QUE EXISTE: os testes chamam as tools pelos helpers do laravel/mcp (`Server::actingAs()->tool()`),
 *   mas o TestResponse não expõe o JSON inteiro; para o snapshot (Spec 12 RN-08) precisamos dele.
 * QUEM USA: tests/Feature/Mcp/*.
 * VEJA TAMBÉM: vendor/laravel/mcp/src/Server/Testing/TestResponse.php.
 */
final class ApoioMcp
{
    /** Cria o usuário do MCP e aponta MCP_USUARIO_EMAIL para ele (Spec 12 RN-03c). */
    public static function usuario(PapelUsuario $papel = PapelUsuario::Revisor, bool $ativo = true): User
    {
        $usuario = User::factory()->create(['papel' => $papel, 'ativo' => $ativo]);
        config(['finances.mcp.usuario_email' => $usuario->email]);

        return $usuario;
    }

    /**
     * O `result` JSON-RPC da chamada (content, structuredContent, isError).
     *
     * @return array<string, mixed>
     */
    public static function resultado(TestResponse $resposta): array
    {
        /** @var array<string, mixed> $tudo */
        $tudo = (fn (): array => $this->response->toArray())->call($resposta);

        /** @var array<string, mixed> */
        return $tudo['result'] ?? [];
    }

    /**
     * O `structuredContent` (os dados que a tool devolveu, já mascarados).
     *
     * @return array<string, mixed>
     */
    public static function dados(TestResponse $resposta): array
    {
        /** @var array<string, mixed> */
        return self::resultado($resposta)['structuredContent'] ?? [];
    }

    /** Um comprovante mínimo, sem arquivo de verdade, no status pedido. */
    public static function documento(User $remetente, StatusDocumento $status): Documento
    {
        $documento = Documento::query()->create([
            'uuid' => (string) Str::uuid(),
            'formato' => FormatoDocumento::NfeXml,
            'nome_original' => 'nota.xml',
            'sha256' => hash('sha256', (string) Str::uuid()),
            'storage_path' => 'documentos/x.xml',
            'mime' => 'text/xml',
            'tamanho_bytes' => 10,
            'enviado_por' => $remetente->id,
        ]);
        // Fixture de teste: monta o estado direto no banco. Código de produção NUNCA faz isso; lá a
        // troca de status passa pela máquina de estados (DocumentoStateMachine).
        DB::table('documentos')->where('id', $documento->id)->update(['status' => $status->value]);

        return $documento->refresh();
    }
}
