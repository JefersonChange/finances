<?php

declare(strict_types=1);

/*
 * O QUE É: mensagens de validação do Laravel em português.
 * POR QUE EXISTE: os erros 422 aparecem direto nos campos da SPA (Spec 13 RN-07); em inglês
 *   ficariam estranhos para o usuário. APP_LOCALE=pt_BR faz o Laravel usar este arquivo.
 * CONCEITOS:
 *   - `:attribute` é trocado pelo nome amigável do campo (seção `attributes` no fim do arquivo).
 *   - Só as regras usadas no projeto estão aqui; regra nova sem tradução aparece com a chave crua
 *     (ex.: "validation.uuid"), fácil de notar e completar.
 * VEJA TAMBÉM: app/Http/Requests/.
 */

return [
    'accepted' => 'O campo :attribute precisa ser aceito.',
    'after_or_equal' => 'O campo :attribute deve ser uma data igual ou posterior a :date.',
    'array' => 'O campo :attribute deve ser uma lista.',
    'before_or_equal' => 'O campo :attribute deve ser uma data igual ou anterior a :date.',
    'boolean' => 'O campo :attribute deve ser verdadeiro ou falso.',
    'date' => 'O campo :attribute não é uma data válida.',
    'date_format' => 'O campo :attribute deve estar no formato :format.',
    'distinct' => 'O campo :attribute tem um valor repetido.',
    'email' => 'Informe um e-mail válido.',
    'exists' => 'O :attribute selecionado não existe.',
    'in' => 'O valor de :attribute não é válido.',
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'list' => 'O campo :attribute deve ser uma lista.',
    'max' => [
        'array' => 'O campo :attribute pode ter no máximo :max itens.',
        'numeric' => 'O campo :attribute deve ser no máximo :max.',
        'string' => 'O campo :attribute pode ter no máximo :max caracteres.',
    ],
    'min' => [
        'array' => 'O campo :attribute precisa ter pelo menos :min item(ns).',
        'numeric' => 'O campo :attribute deve ser pelo menos :min.',
        'string' => 'O campo :attribute precisa ter pelo menos :min caracteres.',
    ],
    'present' => 'O campo :attribute precisa ser enviado.',
    'regex' => 'O formato de :attribute não é válido.',
    'required' => 'Informe o campo :attribute.',
    'string' => 'O campo :attribute deve ser um texto.',
    'unique' => 'Este :attribute já está em uso.',

    'attributes' => [
        'admitido_em' => 'data de admissão',
        'ajustar' => 'ajuste',
        'ate' => 'data final',
        'ativo' => 'ativo',
        'cargo' => 'cargo',
        'centro_custo' => 'centro de custo',
        'cpf' => 'CPF',
        'data_competencia' => 'data de competência',
        'data_pagamento' => 'data de pagamento',
        'de' => 'data inicial',
        'desligado_em' => 'data de desligamento',
        'descricao' => 'descrição',
        'direcao' => 'direção',
        'email' => 'e-mail',
        'funcionario_id' => 'funcionário',
        'idempotency_key' => 'chave de idempotência',
        'ids' => 'lançamentos',
        'motivo' => 'motivo',
        'name' => 'nome',
        'nome' => 'nome',
        'observacao' => 'observação',
        'papel' => 'papel',
        'password' => 'senha',
        'per_page' => 'itens por página',
        'rateios' => 'rateio',
        'rateios.*.funcionario_id' => 'funcionário',
        'rateios.*.percentual' => 'percentual',
        'tipo_id' => 'tipo de lançamento',
        'valor' => 'valor',
        'valor_final' => 'valor final',
    ],
];
