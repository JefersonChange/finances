# Arquitetura do frontend (Vue 3)

> Para iniciantes: cada arquivo tem um cabeçalho explicando o que é e por que existe. Os recursos do Vue estão marcados com `[Vue]`; rode `grep -rn "\[Vue\]" frontend/src` para montar seu roteiro de estudo.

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
| `views/` | Uma página por rota, agrupadas por assunto | `funcionarios/`, `tipos/`, `lancamentos/`, `documentos/` (envio, fila, revisão) |
| `components/base/` | Componentes reutilizáveis sem estado global ([ADR 10](../adr/0010-componentes-base-proprios.md)) | `MoneyInput`, `BaseDataTable<T>`, `BaseModal` |
| `components/<assunto>/` | Componentes de negócio (podem conhecer tipos do domínio) | `lancamentos/RateioEditor`, `lancamentos/ModalMotivo`, `documentos/DocumentViewer`, `documentos/ExtractionField` |
| `composables/` | Lógica reutilizável com estado, um estado por chamada | `useApi`, `useFilters`, `usePagination`, `useUnsavedChanges`, `useExtractionStatus` (polling), `useDocumentViewer`, `useKeyboardShortcuts`, `useRevisaoForm` |
| `directives/` | Diretivas customizadas (comportamento ligado ao DOM) | `v-autofocus`, `v-click-outside`, `v-shortcut` |
| `stores/` | Estado global (Pinia setup stores) | `useAuthStore`, `useTiposStore` (cache), `useNotificacoesStore` |
| `services/api/` | Funções HTTP tipadas, uma por operação | `funcionarios.ts`, `lancamentos.ts`, `documentos.ts`, `erros.ts` |
| `schemas/` | Zod, espelho dos FormRequests + `regras-backend.json` (gerado) | `funcionario.ts`, `lancamento.ts`, `revisao.ts` |
| `types/` | Tipos do domínio, espelho dos Resources | `lancamento.ts`, `funcionario.ts`, `documento.ts` |
| `utils/` | Funções puras | `dinheiro.ts`, `formatar.ts`, `percentual.ts`, `cpf.ts` |

## Dinheiro no front (Invariante I5)
- A API manda e recebe dinheiro como **texto decimal** (`"1234.56"`). Na tela, o `MoneyInput` trabalha com **centavos inteiros** (`Centavos`, um *branded type*).
- Toda conversão passa por `utils/dinheiro.ts`, feita com texto e inteiros. `parseFloat` e `toFixed` são **proibidos pelo lint** nos arquivos de dinheiro (`app/dinheiro-sem-float` no `eslint.config.ts`).
- Percentuais do rateio são **centésimos inteiros** (`33,33% = 3333`): "soma 100" vira "soma 10000", uma conta exata.
- A prévia do valor de cada parte no `RateioEditor` usa a mesma regra da view `partes_rateio` do banco; o valor oficial é sempre o que a API devolve.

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
- **Vitest** (`npm run test`): componentes base, `RateioEditor`, `useFilters`, utils de dinheiro/data, schemas (inclusive o espelho do backend), store, guard, erros 422, regras de lint.
- **Playwright** (`make e2e`): roda num container com a imagem oficial do Playwright (sem instalar bibliotecas do Chromium na máquina) contra a API de desenvolvimento. `e2e/dominio.spec.ts` faz o CRUD da F2 (tipo → funcionários → lançamento com rateio → aprovar).

## Revisão de documento (F3)
**Alvo (ADR 11):** conferir o anexo de um lançamento já cadastrado; tipo só leitura; não cria lançamento. O código da F3 ainda gera lançamentos ao aprovar o documento.

A tela, em `views/documentos/RevisaoView.vue`, é dividida em peças pequenas:

- **`useRevisaoForm`**: guarda o estado do formulário e as regras dos três modos (nota inteira, por item, agrupado). Também valida com `schemaAprovacao` e monta o corpo da API. É testado sem navegador.
- **`DocumentViewer`**: desenha as imagens das páginas, geradas pelo backend, num `canvas`. Por cima fica um `svg` com os `bbox` dos campos. É carregado com `defineAsyncComponent` dentro de `<Suspense>`. Não usa pdf.js ([ADR 4](../adr/0004-extracao-em-cascata.md)).
- **`ContextoRevisao`** (`provide`/`inject` com `InjectionKey`): liga o campo em foco ao retângulo destacado, e o clique num retângulo ao campo correspondente.
- **`useExtractionStatus`**: consulta o status a cada 3 s enquanto o documento processa. Pausa quando a aba fica oculta e espera mais tempo depois de um erro.
- **Erros da validação local e do 422 da API**: usam o **mesmo caminho** (`lancamentos.0.valor`, `ignorados.1.motivo`) e aparecem no mesmo lugar da tela.
- **409 (outra pessoa alterou o documento)**: o que foi digitado fica numa cópia. Depois de recarregar, "Restaurar o que eu digitei" devolve tudo ao formulário.

