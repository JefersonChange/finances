# Spec 13: Arquitetura do frontend

| Campo | Valor |
|---|---|
| Status | Aprovada |
| Fase | F0 (projeto criado, login), F2 (camadas, componentes base, telas de cadastro), F7 (tabela 8.3 completa) |
| Depende de | Spec 01 |
| ADRs relacionados | ADR 8 (SPA + Sanctum), ADR 10 (componentes base próprios), [ADR 14](../adr/0014-graficos-apache-echarts.md) (gráficos) |

## 1. Objetivo
Definir como a SPA Vue é organizada para que um iniciante saiba onde cada coisa fica, que dependências entre camadas são permitidas e onde cada recurso do Vue aparece num uso real.

## 2. Escopo
- **Dentro:** stack, pastas, regra de dependência, cliente HTTP, tratamento de erros (401/403/409/419/422), componentes base, stores, composables, roteamento e guards, dinheiro e datas, acessibilidade, tabela de recursos do Vue, testes do front.
- **Fora:** telas específicas (cada uma na spec do seu domínio).

## 3. Atores e permissões
Rotas têm `meta.papeis`; o guard compara com `useAuthStore().usuario.papel`. Backend continua sendo quem decide (403).

## 4. Regras de negócio
**Stack** (versões estáveis mais recentes na F0)
- **RN-01:** Vue 3.5+ (`<script setup lang="ts">`), Vite, TypeScript `strict`, Vue Router, Pinia (setup stores), Axios, VeeValidate + Zod (**Zod 3** + `@vee-validate/zod`: o adaptador oficial da VeeValidate 4.15 ainda exige Zod 3; alternativa descartada: adaptador próprio para Zod 4), Tailwind CSS 4, Apache ECharts (`echarts`, licença Apache-2.0; alternativa descartada: `vue-chartjs` + Chart.js, que já estava no projeto), Vitest + Vue Test Utils, Playwright, ESLint (flat config, regras recomendadas de Vue + TS), Prettier, `vue-tsc`.

**Camadas** — `views → components → composables → stores/services → api`
- **RN-02:** `components/base/` não importa stores, services nem `api`; recebe tudo por props/model/slots. Garantido por regra `no-restricted-imports` do ESLint.
- **RN-03:** Só `services/api/` importa Axios. Uma função por operação, tipada (`listarItens(filtros): Promise<Paginado<Item>>`).
- **RN-04:** Views orquestram (chamam composables e passam dados); lógica reutilizável com estado vai para composables; funções puras para `utils/`.

**HTTP e erros** (um único `api/cliente.ts`)
- **RN-05:** `withCredentials: true`, `withXSRFToken: true`, base `/api/v1`.
- **RN-06:** 401 → limpa o `useAuthStore` e vai para o login com `?redirect=`. 419 → busca `/sanctum/csrf-cookie` e repete **uma** vez. 403 → toast "Sem permissão". 409 → repassado ao chamador (cada tela trata). 5xx/rede → toast genérico com "tentar de novo".
- **RN-07:** Erros 422 viram erros de campo do VeeValidate por **um único utilitário** (`aplicarErros422(form, erro)`), inclusive campos aninhados (ex.: `documento_ids.0` → `documento_ids[0]`).
- **RN-08:** Schemas Zod em `src/schemas/` espelham os FormRequests (mesmos nomes de campos, limites e mensagens). Mudou um, muda o outro; um comando do backend exporta as regras em JSON e um teste do front compara com os schemas Zod.

**Dinheiro e datas**
- **RN-09:** [Invariante I5] Dinheiro no front é `number` **inteiro em centavos** (tipo de marca `Centavos`) ou string decimal vinda da API; conversão só em `utils/dinheiro.ts` (`decimalParaCentavos("12.34") = 1234`, sem `parseFloat`). Regra de lint proíbe `parseFloat`/`toFixed` em `utils/dinheiro.ts` e nos componentes de dinheiro.
- **RN-10:** Exibição só por `Intl.NumberFormat('pt-BR', {style:'currency', currency:'BRL'})` e `Intl.DateTimeFormat('pt-BR')` via `utils/formatar.ts`. Datas `DATE` da API (`"2026-03-01"`) não passam por `new Date()` (evita pular um dia por fuso).

**Componentes base** (próprios, sem biblioteca de UI — [ADR 10](../adr/0010-componentes-base-proprios.md))
- **RN-11:** `BaseButton`, `BaseInput`, `MoneyInput`, `BaseSelect`, `BaseModal`, `BaseDataTable<T>`, `BaseToast`/`ToastHost`, `BaseTabs`, `BaseSkeleton`, `ErrorBoundary`. Cada um com teste Vitest.

**Acessibilidade**
- **RN-12:** Todo campo tem `<label>` ligado; foco visível (`focus-visible` do Tailwind) em todos os interativos; tudo alcançável por teclado; modais prendem o foco e devolvem ao fechar; toasts em região `aria-live="polite"`; cor nunca é a única informação.

**Recursos do Vue** (cada um num uso real com marcador `[Vue]` na primeira ocorrência do arquivo):

| Recurso | Onde | Fase |
|---|---|---|
| `ref`, `reactive`, `computed` | Revisão (totais da nota), cards do item | F2 |
| `watch` / `watchEffect` | `useFilters` (recarregar), formulário (aplicar sugestão da extração) | F2 |
| `defineProps`/`defineEmits` tipados | todos | F2 |
| `defineModel` (+ modificadores) | `MoneyInput`, `BaseInput` (`.trim`) | F2 |
| Slots e scoped slots | `BaseDataTable` (`#cell-<coluna>`) | F2 |
| Componente genérico `generic="T"` | `BaseDataTable<T>` | F2 |
| `provide`/`inject` com `InjectionKey` | `ContextoRevisao` | F3 |
| Composables | `useApi`, `usePagination`, `useFilters`, `useUnsavedChanges` (F2); `useDocumentViewer`, `useExtractionStatus`, `useKeyboardShortcuts` (F3) | F2/F3 |
| `useTemplateRef` | foco de campo (F2), canvas do PDF (F3) | F2/F3 |
| `Teleport` | `BaseModal`, `ToastHost` | F2 |
| `Transition`/`TransitionGroup` | toasts, linhas da tabela, troca de página do documento | F2/F3 |
| `KeepAlive` | listas de Itens, custos e retornos do item, Fila | F2 |
| `defineAsyncComponent` + `Suspense` | gráficos (F5), `DocumentViewer` (F3) | F3/F5 |
| Diretivas customizadas | `v-click-outside` (modal/menus), `v-autofocus` (F2), `v-shortcut` (F3) | F2/F3 |
| Lazy routes + guards + `meta` | router (papéis, título, `beforeRouteLeave`) | F0/F2 |
| `onErrorCaptured` | `ErrorBoundary` em volta do `<RouterView>` | F2 |
| Pinia setup stores | `useAuthStore` (F0), `useTiposStore`, `useNotificacoesStore` (F2) | F0/F2 |
| `v-memo` ou `shallowRef` | lista de lançamentos, itens da nota | F2/F3 |

## 5. Invariantes envolvidas
- **I5:** RN-09.

## 6. Modelo de dados
Tipos em `src/types/` espelham os Resources da API (`Lancamento`, `Item`, `Documento`, `ExtractionResult`...). Dinheiro tipado como `string` (decimal da API) ou `Centavos`.

## 7. Contratos
Consome a API `/api/v1` das specs de domínio. Proxy do Vite em dev para mesma origem (evita CORS e simplifica o cookie).

## 8. Interface
- `AuthLayout` (login) e `AppLayout` (menu lateral por papel, cabeçalho com usuário e sair, `<RouterView>` dentro de `ErrorBoundary` e `KeepAlive` para as listas).
- Título da página vindo de `meta.titulo`.
- Página 403 e 404.
- Estados padrão de cada tela: vazio, carregando (skeleton), erro (mensagem + tentar de novo), sucesso, sem permissão. `useApi` padroniza `carregando`, `erro`, `dados`.

## 9. Casos de borda e modos de falha
- Usuário com papel trocado durante a sessão → `/me` é recarregado ao focar a janela; guard reavalia.
- `MoneyInput` recebendo colagem "R$ 1.234,56" → aceita; "1,2,3" → mantém o último valor válido e mostra erro.

## 10. Critérios de aceite
- **RN-02:** Dado um componente em `base/` importando um store, quando roda o lint, então falha.
- **RN-07:** Dada resposta 422 com `documento_ids.1`, então o erro aparece no segundo anexo da lista.
- **RN-09:** Dado "1234.56" da API, então `MoneyInput` mostra "R$ 1.234,56" e emite `123456`; digitando "0,1" + "0,2" o total é exatamente 30 centavos.
- **RN-06:** Dada uma 419, então o cliente busca o CSRF e repete uma vez; na segunda 419, mostra erro.
- **F7:** `grep -r "\[Vue\]" frontend/src` encontra todos os recursos da tabela.

## 11. Testes planejados
- Vitest: `MoneyInput`, `BaseDataTable` (slots, genérico, `chaveLinha`), `useFilters` (URL), `aplicarErros422`, `utils/dinheiro`, `utils/formatar`, `validarCpf`/`validarCnpj`, cliente HTTP (401/419), guard.
- Script de verificação da tabela `[Vue]` (F7).
- Playwright: fluxos das specs de domínio.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q13.1:** schemas Zod escritos à mão + teste de comparação com os FormRequests (RN-08).
- **Q13.2:** sem tema escuro na v1.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q13.1 e Q13.2 decididas | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F0: projeto criado, cliente HTTP (RN-05/RN-06), utilitário de 422 (RN-07, em `services/api/erros.ts`), regras de lint RN-02/RN-03 com teste, `BaseInput`/`BaseButton`, guard e `useAuthStore`. Zod 3 + adaptador | Implementação da F0 |
| 2026-12-13 | F1 (só backend): os schemas Zod dos FormRequests novos (funcionário, tipo, lançamento, usuário) entram na F2 junto com as telas | Implementação da F1 |
| 2026-12-13 | F2: componentes base (RN-11) com testes, utils de dinheiro/percentual sem float + regra de lint (RN-09), `aplicarErros422` (RN-07), toasts para 403/5xx/rede (RN-06), `schemas:exportar` + teste de espelho (RN-08), composables, diretivas, KeepAlive, ErrorBoundary; ADR 10. Pasta de componentes de negócio por assunto (`components/lancamentos/`) em vez de `components/domain/` | Fim da F2 |
| 2026-12-13 | `pdfjs-dist` retirado do RN-01: o visualizador da revisão desenha as imagens das páginas geradas pelo backend (ADR 4) | F3 |
| 2026-12-13 | Exemplos e tabela 8.3 sem `RateioEditor` nem funcionário (ADR 12). Status → Em revisão | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Status → Aprovada (mudança de escopo, ADR 12) | Aprovação explícita do usuário |
| 2026-12-17 | `vue-chartjs` + Chart.js saem do RN-01; gráficos usam Apache ECharts (`echarts`, Apache-2.0) | Pedido do usuário (ADR 14) |
