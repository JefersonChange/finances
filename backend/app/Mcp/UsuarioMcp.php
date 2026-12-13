<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Models\User;
use Illuminate\Support\Facades\Config;

/**
 * O QUE É: responde "em nome de quem o MCP age agora?" e "o MCP está ligado?".
 * POR QUE EXISTE: [Spec 12 RN-03c] o MCP age como o usuário de MCP_USUARIO_EMAIL, com as mesmas
 *   Policies da API. A resposta é lida da config e do banco A CADA chamada: desativar o usuário
 *   corta o MCP na hora (Spec 01 RN-06).
 * QUEM USA: AutenticarClienteMcp (HTTP), FinancesServer (stdio), McpController::status (tela).
 * CONCEITOS:
 *   - E-mail vazio = MCP desligado (nem confere o token).
 *   - Usuário inexistente ou desativado = `usuario()` devolve null e toda chamada é recusada.
 * VEJA TAMBÉM: config/finances.php (chave `mcp`), docs/specs/12-servidor-mcp.md.
 */
final class UsuarioMcp
{
    public function ligado(): bool
    {
        return $this->email() !== '';
    }

    /** O usuário ativo em nome de quem o MCP age, ou null se não houver um válido. */
    public function usuario(): ?User
    {
        if (! $this->ligado()) {
            return null;
        }

        return User::query()->where('email', $this->email())->where('ativo', true)->first();
    }

    public function tokenConfigurado(): bool
    {
        return preg_match('/^[0-9a-f]{64}$/', $this->hashDoToken()) === 1;
    }

    /**
     * [Spec 12 RN-03] Confere o token recebido comparando o SHA-256 dele com o hash do .env.
     * `hash_equals` compara em tempo constante: o tempo da resposta não revela quantos caracteres
     * bateram (ataque de tempo).
     */
    public function tokenConfere(?string $token): bool
    {
        if ($token === null || $token === '' || ! $this->tokenConfigurado()) {
            return false;
        }

        return hash_equals($this->hashDoToken(), hash('sha256', $token));
    }

    private function email(): string
    {
        return trim(Config::string('finances.mcp.usuario_email', ''));
    }

    private function hashDoToken(): string
    {
        return strtolower(trim(Config::string('finances.mcp.token_hash', '')));
    }
}
