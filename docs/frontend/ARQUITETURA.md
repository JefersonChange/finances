# Arquitetura do frontend (Vue 3)

> Para iniciantes: cada arquivo tem um cabeçalho explicando o que é e por que existe. Os recursos do Vue estão marcados com `[Vue]`; rode `grep -rn "\[Vue\]" frontend/src` para montar seu roteiro de estudo.
>
> O passo a passo para criar um módulo novo, com os arquivos e os nomes reais, está em [trainee.md](./trainee.md).

## Regra de dependência

```mermaid
flowchart LR
    V[views/<br/>uma por rota] --> C[components/]
    V --> CO[composables/]
    C --> CO
    CO --> S[stores/ Pinia]
    CO --> API[services/api/]
    S --> API
    API --> AX[(Axios → /api/v1)]
    B[components/base/] -. proibido .-x S
    B -. proibido .-x API
```

- **views** orquestram: chamam composables/stores e passam dados aos componentes.
- **components/base** são "burros": recebem tudo por props, `v-model` e slots. Não importam store, service nem Axios (regra de lint, Spec 13 RN-02).
- **services/api** é a única pasta que conhece o Axios (regra de lint, Spec 13 RN-03). Stores e views perguntam o status de um erro por `services/api/erros.ts`.
- Há um teste (`src/__tests__/regrasDeArquitetura.spec.ts`) que prova que essas regras de lint disparam.

## Pastas de `src/`

| Pasta | O que pertence | Exemplos |
|---|---|---|
| `main.ts` | Cria o app, liga Pinia, router, diretivas globais e os callbacks de erro da API | |
| `router/` | Rotas (lazy), guard de login/papel, título da aba | `index.ts` |
| `layouts/` | Moldura das páginas: menu por papel, `ErrorBoundary`, `KeepAlive`, `ToastHost` | `AuthLayout`, `AppLayout` |
| `views/` | Uma página por rota, agrupadas por assunto | `itens/` (lista, formulário, detalhe, custos, retornos), `tipos/`, `lancamentos/LancamentoFormView`, `documentos/`, `configuracoes/ConfiguracoesMcpView` |
| `components/base/` | Componentes reutilizáveis sem estado global ([ADR 10](../adr/0010-componentes-base-proprios.md)) | `MoneyInput`, `BaseDataTable<T>`, `BaseModal` |
| `components/<assunto>/` | Componentes de negócio (podem conhecer tipos do domínio) | `lancamentos/ModalAjuste`, `lancamentos/ModalMotivo`, `documentos/DocumentViewer`, `documentos/ExtractionField`, `mcp/PainelLacunasMcp` |
| `composables/` | Lógica reutilizável com estado, um estado por chamada | `useApi`, `useFilters`, `usePagination`, `useUnsavedChanges`, `useExtractionStatus` (polling), `useDocumentViewer`, `useKeyboardShortcuts`, `useRevisaoForm` |
| `directives/` | Diretivas customizadas (comportamento ligado ao DOM) | `v-autofocus`, `v-click-outside`, `v-shortcut` |
| `stores/` | Estado global (Pinia setup stores) | `useAuthStore`, `useTiposStore` (cache), `useNotificacoesStore` |
| `services/api/` | Funções HTTP tipadas, uma por operação | `itens.ts`, `lancamentos.ts`, `documentos.ts`, `mcp.ts`, `erros.ts` |
| `schemas/` | Zod, espelho dos FormRequests + `regras-backend.json` (gerado) | `item.ts`, `lancamento.ts`, `revisao.ts` |
| `types/` | Tipos do domínio, espelho dos Resources | `lancamento.ts`, `item.ts`, `documento.ts`, `mcp.ts` |
| `utils/` | Funções puras | `dinheiro.ts`, `formatar.ts`, `rotasItemLancamento.ts` |

## Dinheiro no front (Invariante I5)
- A API manda e recebe dinheiro como **texto decimal** (`"1234.56"`). Na tela, o `MoneyInput` trabalha com **centavos inteiros** (`Centavos`, um *branded type*).
- Toda conversão passa por `utils/dinheiro.ts`, feita com texto e inteiros. `parseFloat` e `toFixed` são **proibidos pelo lint** nos arquivos de dinheiro (`app/dinheiro-sem-float` no `eslint.config.ts`).
- Não há divisão de valores na tela: cada lançamento pertence a um item e conta inteiro para ele ([ADR 12](../adr/0012-controle-financeiro-por-item.md)).

## Schemas espelhados (Spec 13 RN-08)
```mermaid
flowchart LR
    FR[FormRequest do Laravel] -->|php artisan schemas:exportar| J[frontend/src/schemas/regras-backend.json]
    J --> T1[Vitest espelhoBackend.spec.ts compara com o Zod]
    FR --> T2[Pest ExportarRegrasValidacaoTest confere que o JSON está atualizado]
```
Mudou um FormRequest? Rode `docker compose exec backend php artisan schemas:exportar` e ajuste o schema Zod até o teste do front passar.

## Estados padrão de uma tela
`useApi` devolve `carregando`, `erro` e `dados`. O `BaseDataTable` recebe os três e desenha skeleton, mensagem com "Tentar de novo" ou as linhas. Erros que toda tela trata igual (403, 5xx, rede fora) viram toast pelo callback registrado no `main.ts`; 409 e 422 ficam com a tela (422 vai para os campos por `aplicarErros422`).

## Autenticação (ADR 8)
1. O `cliente.ts` envia o cookie de sessão (`withCredentials`) e o token CSRF (`withXSRFToken`).
2. `419` → busca um novo cookie CSRF e repete a requisição **uma** vez.
3. `401` → o `main.ts` limpa o `useAuthStore` e leva ao login com `?redirect=`.
4. O guard do router chama `/me` na primeira navegação para saber se já existe sessão.

## Testes
- **Vitest** (`npm run test`): componentes base, `ItensView`, `useFilters`, utils de dinheiro/data, schemas (inclusive o espelho do backend), store, guard, erros 422, regras de lint.
- **Playwright** (`make e2e`): roda num container com a imagem oficial do Playwright (sem instalar bibliotecas do Chromium na máquina) contra a API de desenvolvimento. `e2e/dominio.spec.ts` faz o CRUD de domínio (tipo → item → custo e retorno → aprovar → linha do tempo do item) e prova que item inativo não aceita custo novo.

## Revisão de documento (F3)
**ADR 11:** no cadastro o comprovante entra primeiro e a extração preenche o formulário de lançamento; o humano escolhe o tipo e salva. Conferir o anexo não cria nem aprova lançamento.

A tela, em `views/documentos/RevisaoView.vue`, é dividida em peças pequenas:

- **`useRevisaoForm`**: cabeçalho fiscal e itens só para conferir o total. Valida com `schemaAprovacao` e monta o corpo da API. É testado sem navegador.
- **`DocumentViewer`**: desenha as imagens das páginas, geradas pelo backend, num `canvas`. Por cima fica um `svg` com os `bbox` dos campos. É carregado com `defineAsyncComponent` dentro de `<Suspense>`. Não usa pdf.js ([ADR 4](../adr/0004-extracao-em-cascata.md)).
- **`ContextoRevisao`** (`provide`/`inject` com `InjectionKey`): liga o campo em foco ao retângulo destacado, e o clique num retângulo ao campo correspondente.
- **`useExtractionStatus`**: consulta o status a cada 3 s enquanto o documento processa. Pausa quando a aba fica oculta e espera mais tempo depois de um erro.
- **Erros da validação local e do 422 da API**: usam o **mesmo caminho** (`campos.valor_total`) e aparecem no mesmo lugar da tela.
- **409 (outra pessoa alterou o documento)**: o que foi digitado fica numa cópia. Depois de recarregar, "Restaurar o que eu digitei" devolve tudo ao formulário.

## Configurações MCP (F6)
A tela `views/configuracoes/ConfiguracoesMcpView.vue` ([Spec 12](../specs/12-servidor-mcp.md) seção 8) **não gera token** (Q12.4: o token é gerado na máquina, com `make mcp-token`). Ela mostra:

- **Status** (todos os papéis): ligado ou desligado, em nome de qual usuário o MCP age e se há token. A API nunca manda o token nem o hash. Desligado → a tela diz o que falta.
- **Como conectar**: o passo a passo, com a URL que vem da API (`APP_URL` + `/mcp`).
- **Lacunas** (só admin): `components/mcp/PainelLacunasMcp.vue`, montado com `v-if`. Para os outros papéis o componente nem é criado, então a API das lacunas (que daria 403) nunca é chamada.

