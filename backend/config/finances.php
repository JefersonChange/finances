<?php

declare(strict_types=1);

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
];
