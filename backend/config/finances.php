<?php

declare(strict_types=1);
use App\Extracao\Extratores\LocalVisionExtractor;
use App\Extracao\Extratores\NfeXmlExtractor;
use App\Extracao\Extratores\PdfTextLayerExtractor;

/*
 * O QUE É: configurações próprias deste sistema (as do Laravel ficam nos outros arquivos de config/).
 * POR QUE EXISTE: o código lê `config('finances.x')` e nunca `env()` direto: o Laravel guarda a
 *   config em cache em produção, e `env()` fora de config/ passa a devolver null.
 * QUEM USA: App\Support\Cpf (cpf_hash_key).
 * VEJA TAMBÉM: .env.example, docs/specs/02-funcionarios.md (RN-03).
 */

return [
    /*
     * [Spec 02 RN-03] Chave do HMAC-SHA256 que gera `funcionarios.cpf_hash`.
     * [Decisão] Separada da APP_KEY: a APP_KEY cifra o CPF, esta gera o hash de busca.
     * Perder qualquer uma das duas deixa os CPFs ilegíveis ou impossíveis de buscar (README).
     */
    'cpf_hash_key' => (string) env('CPF_HASH_KEY', ''),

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
];
