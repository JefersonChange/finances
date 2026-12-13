<?php

declare(strict_types=1);
use App\Extracao\Extratores\LocalVisionExtractor;
use App\Extracao\Extratores\NfeXmlExtractor;
use App\Extracao\Extratores\PdfTextLayerExtractor;

/*
 * O QUE É: configurações próprias deste sistema (as do Laravel ficam nos outros arquivos de config/).
 * POR QUE EXISTE: o código lê `config('finances.x')` e nunca `env()` direto: o Laravel guarda a
 *   config em cache em produção, e `env()` fora de config/ passa a devolver null.
 * QUEM USA: a cascata de extração (`extratores`), o envio de documentos (`documentos`) e quem mais
 *   ler `config('finances.*')`.
 * VEJA TAMBÉM: .env.example.
 */

return [
    /*
     * [Spec 06 RN-05] [ADR 4] Ordem da cascata de extração: a primeira com sucesso vence.
     * A F4 acrescenta o LocalVisionExtractor no fim (o mais caro e menos confiável).
     */
    'extratores' => [
        NfeXmlExtractor::class,
        PdfTextLayerExtractor::class,
        // F4: o mais caro por último (modelo de visão local em CPU). OLLAMA_MODEL vazio = desligado.
        LocalVisionExtractor::class,
    ],

    /* [Spec 05 RN-02] Limites de upload. */
    'documentos' => [
        'tamanho_maximo_kb' => 20 * 1024,
        'arquivos_por_envio' => 20,
        'paginas_maximo' => 30,
        // [Spec 05 RN-06] Lado maior das imagens geradas para o visualizador e o modelo.
        'lado_maximo_px' => 2000,
    ],

    /*
     * [Spec 12 RN-03, RN-03c] Servidor MCP local (Q12.4).
     * - usuario_email: o MCP age em nome deste usuário (Policies, autoria, auditoria).
     *   Vazio = MCP desligado.
     * - token_hash: SHA-256 (hex) do token. O token em texto NUNCA fica em arquivo; quem gera é
     *   `php artisan mcp:gerar-token` (make mcp-token), que grava só este hash no .env.
     * - chamadas_por_minuto: RN-11 (há um token só).
     */
    'mcp' => [
        'usuario_email' => env('MCP_USUARIO_EMAIL', ''),
        'token_hash' => env('MCP_TOKEN_HASH', ''),
        'chamadas_por_minuto' => 60,
    ],

    /* Endereço da SPA, para montar links (ex.: `link_revisao` do rascunho criado pelo MCP). */
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),
];
