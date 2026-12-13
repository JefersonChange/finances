<?php

declare(strict_types=1);

namespace App\Actions\Mcp;

use App\Actions\Auditoria\RegistrarAuditoria;
use RuntimeException;

/**
 * O QUE É: gera um token novo para o cliente MCP local e grava SÓ o hash dele no .env.
 * POR QUE EXISTE: [Spec 12 RN-03b] Q12.4: o MCP é só local, com um token fixo. Quem administra a
 *   máquina roda `make mcp-token`; o token aparece uma vez na tela para colar no cliente.
 * QUEM USA: o comando `mcp:gerar-token` (app/Console/Commands/GerarTokenMcpCommand.php).
 * CONCEITOS:
 *   - Token = 32 bytes de `random_bytes` (gerador criptográfico) em hexadecimal (64 caracteres).
 *   - Hash = SHA-256 do token, em hexadecimal. Do hash não dá para voltar ao token: quem lê o .env
 *     não consegue montar o token (Spec 12, seção 9). Por isso basta um hash simples: o token já é
 *     aleatório e longo; senha de pessoa é que precisaria de bcrypt.
 *   - Rodar de novo substitui a linha MCP_TOKEN_HASH: o token anterior para de funcionar na hora.
 *     É assim que se "revoga" o acesso.
 *   - O token em texto NUNCA é gravado (arquivo, log, banco, auditoria). Só é devolvido a quem
 *     chamou, para mostrar uma vez.
 *   - [Spec 12 RN-12] Auditoria `mcp.token_gerado`, sem o token e sem o hash, feita pelo
 *     "sistema" (ninguém logado roda comandos Artisan).
 * VEJA TAMBÉM: app/Http/Middleware/AutenticarClienteMcp.php (onde o hash é conferido).
 */
final class GerarTokenMcp
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /**
     * @param  string  $arquivoEnv  caminho do .env (nos testes, um arquivo temporário)
     * @return string o token em texto, para mostrar UMA vez
     */
    public function executar(string $arquivoEnv): string
    {
        if (! is_file($arquivoEnv) || ! is_writable($arquivoEnv)) {
            throw new RuntimeException("Não consigo gravar em {$arquivoEnv}. Rode `make setup` antes.");
        }

        $token = bin2hex(random_bytes(32));
        $linha = 'MCP_TOKEN_HASH='.hash('sha256', $token);

        $conteudo = (string) file_get_contents($arquivoEnv);
        $novo = preg_match('/^MCP_TOKEN_HASH=.*$/m', $conteudo) === 1
            ? (string) preg_replace('/^MCP_TOKEN_HASH=.*$/m', $linha, $conteudo)
            : rtrim($conteudo, "\n")."\n".$linha."\n";

        file_put_contents($arquivoEnv, $novo, LOCK_EX);

        $this->auditoria->executar('mcp.token_gerado', null, null);

        return $token;
    }
}
