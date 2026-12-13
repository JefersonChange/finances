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

| Pasta | O que pertence | Exemplo (F0) |
|---|---|---|
| `main.ts` | Cria o app, liga Pinia, router e o callback de sessão perdida | |
| `router/` | Rotas (lazy), guard de login/papel, título da aba | `index.ts` |
| `layouts/` | Moldura das páginas | `AuthLayout`, `AppLayout` |
| `views/` | Uma página por rota | `LoginView`, `InicioView` |
| `components/base/` | Componentes reutilizáveis sem estado global | `BaseInput`, `BaseButton` |
| `components/domain/` (F2+) | Componentes de negócio | `RateioEditor` |
| `composables/` (F2+) | Lógica reutilizável com estado | `useFilters` |
| `stores/` | Estado global (Pinia setup stores) | `useAuthStore` |
| `services/api/` | Funções HTTP tipadas, uma por operação | `auth.ts`, `cliente.ts`, `erros.ts` |
| `schemas/` | Zod, espelho dos FormRequests | `login.ts` |
| `types/` | Tipos do domínio, espelho dos Resources | `usuario.ts`, `router.d.ts` |
| `utils/` | Funções puras | (F2: `formatarMoeda`) |

## Autenticação (ADR 8)
1. O `cliente.ts` envia o cookie de sessão (`withCredentials`) e o token CSRF (`withXSRFToken`).
2. `419` → busca um novo cookie CSRF e repete a requisição **uma** vez.
3. `401` → o `main.ts` limpa o `useAuthStore` e leva ao login com `?redirect=`.
4. O guard do router chama `/me` na primeira navegação para saber se já existe sessão.

## Testes
- **Vitest** (`npm run test:unit`): componentes base, store, guard, schema, erros 422, regras de lint.
- **Playwright** (`make e2e`): roda num container com a imagem oficial do Playwright (sem instalar bibliotecas do Chromium na máquina) contra a API de desenvolvimento.
