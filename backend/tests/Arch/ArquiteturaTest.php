<?php

declare(strict_types=1);

/*
 * O QUE É: testes de arquitetura (Pest `arch()`): regras sobre o CÓDIGO, não sobre o comportamento.
 * POR QUE EXISTE: as regras do CLAUDE.md e da Spec 14 viram teste; quem quebrar uma delas fica sabendo no CI.
 * VEJA TAMBÉM: docs/backend/ARQUITETURA.md, docs/specs/14-infraestrutura-e-qualidade.md (RN-10).
 */

arch('todo arquivo de app/ declara strict_types (PROMPT seção 5.6)')
    ->expect('App')
    ->toUseStrictTypes();

arch('não sobra dump/dd/var_dump esquecido no código')
    ->expect(['dd', 'dump', 'var_dump', 'ray', 'die'])
    ->not->toBeUsed();

arch('Controllers não falam direto com o banco: regra de negócio fica em app/Actions')
    ->expect('App\Http\Controllers')
    ->not->toUse(['Illuminate\Support\Facades\DB']);

arch('Actions são classes finais com um único ponto de entrada')
    ->expect('App\Actions')
    ->toBeFinal()
    ->toHaveMethod('executar');

arch('Enums do domínio são backed enums de string')
    ->expect('App\Enums')
    ->toBeStringBackedEnums();
