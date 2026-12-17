<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\ConsultarLancamentos;
use App\Mcp\Tools\CriarRascunhoLancamento;
use App\Mcp\Tools\ListarGrupos;
use App\Mcp\Tools\ListarItens;
use App\Mcp\Tools\ListarPendenciasRevisao;
use App\Mcp\Tools\ListarTiposLancamento;
use App\Mcp\Tools\RankingRoi;
use App\Mcp\Tools\RegistrarLacuna;
use App\Mcp\Tools\ResumoItem;
use App\Mcp\UsuarioMcp;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Transport\StdioTransport;

/**
 * O QUE É: o servidor MCP do Finances: as instruções para o modelo e a lista das 9 tools.
 * POR QUE EXISTE: [Spec 12] deixar um cliente MCP local (Claude Code, Claude Desktop...) consultar
 *   os dados e propor rascunhos sem preencher formulários, sem aprovar nada e sem ver CPF/CNPJ.
 * QUEM USA: routes/ai.php (HTTP em /mcp e o `stdio` local `finances`).
 * CONCEITOS:
 *   - [Laravel] laravel/mcp: `$tools` lista as classes; o pacote monta `tools/list` e chama o
 *     `handle()` da tool certa em `tools/call`. As instruções vão para o cliente no `initialize`.
 *   - [Invariante I2] NÃO existe, e não pode existir, tool que aprova, rejeita, exclui lançamento ou
 *     documento, nem que fecha mês. O MCP só lê e cria RASCUNHOS: quem transforma proposta em fato
 *     é uma pessoa, na tela (ADR 1). O teste ToolsProibidasTest falha se aparecer uma tool com
 *     `aprov`, `rejeit`, `exclu`, `delet`, `fech` ou `close` no nome. Não "conserte" o teste.
 *   - [Spec 12 RN-03a] stdio: roda dentro do container (`docker compose exec`), sem token HTTP;
 *     quem tem acesso ao container já tem acesso ao .env. O usuário continua sendo o de
 *     MCP_USUARIO_EMAIL, relido a cada chamada (desativar o usuário corta o MCP na hora).
 * VEJA TAMBÉM: app/Mcp/Tools/FerramentaMcp.php, app/Http/Middleware/AutenticarClienteMcp.php,
 *   docs/specs/12-servidor-mcp.md.
 */
#[Name('Finances')]
#[Version('1.0.0')]
#[Instructions(<<<'MD'
    Servidor do Finances, um controle financeiro por item (cartão de crédito, curso, carro...). Cada
    lançamento é um custo ou um retorno de um item.

    Regras para você, modelo:
    1. Todo número da sua resposta (valores, totais, saldo, ROI) deve vir das ferramentas. Não some,
       não estime e não calcule por conta própria: para totais use resumo_item ou ranking_roi.
    2. Este servidor não aprova nada. criar_rascunho_lancamento só cria RASCUNHOS, que uma pessoa
       revisa e aprova na tela. Não existe ferramenta para aprovar, rejeitar, excluir ou fechar mês.
    3. Quando não conseguir responder com as ferramentas, chame registrar_lacuna com a pergunta, e
       diga isso à pessoa em vez de inventar uma resposta.
    4. Valores monetários são texto decimal com ponto ("123.45"), em reais. Envie valores no mesmo
       formato. Datas: AAAA-MM-DD; meses: AAAA-MM. Os relatórios usam a data de competência.
    5. CPF e CNPJ aparecem como [CPF] e [CNPJ]: os dados foram mascarados de propósito.
    6. Um item pode ter um grupo (Educação, Moradia...). O grupo é opcional. Use listar_grupos
       para ver id, nome e cor. Criar, editar e excluir grupo é na tela, não por ferramenta.
    MD)]
final class FinancesServer extends Server
{
    /** [Invariante I2] Só leitura + rascunho + lacuna. Veja o cabeçalho antes de adicionar algo. */
    protected array $tools = [
        ListarItens::class,
        ListarGrupos::class,
        ListarTiposLancamento::class,
        ConsultarLancamentos::class,
        ResumoItem::class,
        RankingRoi::class,
        ListarPendenciasRevisao::class,
        CriarRascunhoLancamento::class,
        RegistrarLacuna::class,
    ];

    protected array $resources = [];

    protected array $prompts = [];

    protected function boot(): void
    {
        // No HTTP, quem define o usuário é o middleware AutenticarClienteMcp. No stdio não há
        // middleware: o usuário de MCP_USUARIO_EMAIL é resolvido a cada `$request->user()`.
        if ($this->transport instanceof StdioTransport) {
            app('auth')->resolveUsersUsing(fn () => app(UsuarioMcp::class)->usuario());
        }
    }
}
