<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Mcp\GerarTokenMcp;
use App\Mcp\UsuarioMcp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;

/**
 * O QUE É: `php artisan mcp:gerar-token` (ou `make mcp-token`): cria um token novo para o cliente
 *   MCP local, mostra o token UMA vez e grava só o hash dele no .env.
 * POR QUE EXISTE: [Spec 12 RN-03b] Q12.4: o MCP é só local, com um token fixo. Não há tela de
 *   tokens: quem administra a máquina (tem acesso ao .env) gera e troca o token por aqui.
 * QUEM USA: a pessoa que administra a máquina; o alvo `mcp-token` do Makefile.
 * CONCEITOS:
 *   - Rodar de novo troca o token: o anterior para de funcionar na hora (é a "revogação").
 *   - O token aparece só na saída deste comando. Ele não é gravado em arquivo, log ou banco.
 *   - O trecho de configuração mostrado serve para colar no cliente (Claude Code: `.mcp.json` ou
 *     `claude mcp add`).
 * VEJA TAMBÉM: app/Actions/Mcp/GerarTokenMcp.php, README.md (seção "Conectar um cliente MCP").
 */
final class GerarTokenMcpCommand extends Command
{
    protected $signature = 'mcp:gerar-token {--env= : Caminho do .env (padrão: o .env do backend)}';

    protected $description = 'Gera um token novo para o cliente MCP local e grava só o hash no .env (o anterior deixa de valer)';

    public function handle(GerarTokenMcp $gerar, UsuarioMcp $usuarioMcp): int
    {
        $arquivo = is_string($this->option('env')) && $this->option('env') !== ''
            ? $this->option('env')
            : base_path('.env');

        $token = $gerar->executar($arquivo);
        $url = rtrim(Config::string('app.url'), '/').'/mcp';

        $this->newLine();
        $this->warn('Token do MCP (aparece SÓ agora; guarde no cliente MCP, não em arquivo do projeto):');
        $this->line($token);
        $this->newLine();
        $this->info('Claude Code, pela linha de comando:');
        $this->line("  claude mcp add --transport http finances {$url} --header \"Authorization: Bearer {$token}\"");
        $this->newLine();
        $this->info('Ou num arquivo de configuração MCP (ex.: .mcp.json fora do repositório):');
        $this->line((string) json_encode([
            'mcpServers' => ['finances' => [
                'type' => 'http',
                'url' => $url,
                'headers' => ['Authorization' => "Bearer {$token}"],
            ]],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->newLine();
        $this->line("O hash foi gravado em {$arquivo} (MCP_TOKEN_HASH). O token anterior, se havia, não vale mais.");

        if ($usuarioMcp->usuario() === null) {
            $this->warn('Atenção: MCP_USUARIO_EMAIL está vazio ou não aponta para um usuário ATIVO. O MCP recusa as chamadas até isso ser corrigido.');
        }

        return self::SUCCESS;
    }
}
