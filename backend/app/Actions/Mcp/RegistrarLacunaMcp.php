<?php

declare(strict_types=1);

namespace App\Actions\Mcp;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Models\McpLacuna;
use App\Models\User;
use App\Privacidade\PiiMasker;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: grava uma pergunta que o cliente MCP não conseguiu responder com as tools.
 * POR QUE EXISTE: [Spec 12 RN-09] as lacunas mostram o que falta no MCP (nova tool, busca
 *   textual, RAG na Spec 15). A tool `registrar_lacuna` só valida a entrada e chama esta Action.
 * QUEM USA: App\Mcp\Tools\RegistrarLacuna.
 * CONCEITOS:
 *   - [Invariante I9] [Spec 11 RN-06(c)] pergunta e contexto são mascarados ANTES do INSERT:
 *     o texto original, com um CPF que o modelo tenha repetido, nunca chega ao banco.
 *   - [Spec 12 RN-12] A auditoria `mcp.lacuna_registrada` fica na mesma transação da lacuna.
 * VEJA TAMBÉM: app/Models/McpLacuna.php, docs/specs/12-servidor-mcp.md.
 */
final class RegistrarLacunaMcp
{
    public function __construct(
        private readonly PiiMasker $masker,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(string $pergunta, ?string $contexto, User $usuario): McpLacuna
    {
        return DB::transaction(function () use ($pergunta, $contexto, $usuario): McpLacuna {
            $lacuna = McpLacuna::query()->create([
                'pergunta' => $this->masker->mask(trim($pergunta)),
                'contexto' => $contexto === null || trim($contexto) === '' ? null : $this->masker->mask(trim($contexto)),
                'user_id' => $usuario->id,
            ]);

            // Sem o texto da pergunta: a auditoria registra QUE houve uma lacuna; o texto fica na tabela.
            $this->auditoria->executar('mcp.lacuna_registrada', $lacuna, $usuario);

            return $lacuna;
        });
    }
}
