# ADR 10: Componentes base próprios em vez de biblioteca de UI

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-13 |
| Specs | 13 |

## Contexto
O front precisa de ~15 componentes de interface: campos, seleção, modal, tabela, abas, notificações. O PROMPT (seção 8.1) pede que o projeto sirva de material de estudo de Vue 3 e que cada recurso do Vue apareça num uso real (tabela 8.3). Também exige acessibilidade mínima (label, foco visível, teclado) e dinheiro sem float.

## Decisão
Escrever os componentes base no próprio projeto, em `frontend/src/components/base/`, com Tailwind CSS, sem biblioteca de componentes. Cada um:
- recebe tudo por props, `v-model` e slots e **não importa store, service nem Axios** (lint, Spec 13 RN-02);
- tem acessibilidade embutida (label ligado, `aria-*`, foco visível, teclado);
- tem teste Vitest.

## Alternativas consideradas
- **PrimeVue / Vuetify / Element Plus:** prontos e completos, mas escondem justamente o que o projeto quer ensinar (`defineModel`, componente genérico, `Teleport`, scoped slots); trazem um sistema visual próprio que brigaria com o Tailwind; e o `MoneyInput` deles trabalha com `number` em reais (float), o que viola a I5.
- **Headless UI / Radix Vue:** resolvem bem a acessibilidade de modal e abas, mas seriam uma dependência a mais para dois componentes. Os padrões WAI-ARIA necessários (foco preso no modal, setas nas abas) cabem em poucas dezenas de linhas, comentadas.

## Consequências
- Mais código nosso para manter (cerca de 15 arquivos pequenos), coberto por testes.
- Nenhuma dependência nova de UI.
- Quem estuda o projeto vê cada recurso do Vue aplicado num componente real, com o marcador `[Vue]`.
- Componentes mais avançados (ex.: datepicker com calendário) usam o controle nativo do navegador (`<input type="date">`) em vez de serem reescritos.
