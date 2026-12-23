# Resumo da pasta frontend

A pasta `frontend/` é uma SPA em Vue 3 com TypeScript estrito e Vite, que conversa com a API Laravel em `/api/v1` pelo proxy do Vite.
O ponto de entrada é `src/main.ts`, que liga Pinia, o router, as diretivas globais e os callbacks de erro da API.
`src/router/index.ts` define rotas lazy dentro de `AuthLayout` e `AppLayout`, com um guard que confere login e papel (o backend continua sendo quem protege os dados).
As telas ficam em `src/views/`, uma por rota e agrupadas por assunto: itens, grupos, tipos, lançamentos, documentos, avisos, relatórios e configurações do MCP.
O fluxo de dependência é `views → components → composables → stores/services → api`, e `components/base/` (BaseDataTable, MoneyInput, BaseModal...) não importa store nem service.
`src/services/api/` é a única pasta que conhece o Axios: `cliente.ts` envia o cookie de sessão e o token CSRF do Sanctum e trata 401/419 de forma central.
O estado global usa stores Pinia (`auth`, `tipos`, `notificacoes`), e a lógica reutilizável fica em composables como `useApi`, `useFilters`, `usePagination` e `useExtractionStatus`.
Os schemas Zod em `src/schemas/` espelham os FormRequests do Laravel através de `regras-backend.json`, e dinheiro circula em centavos inteiros via `utils/dinheiro.ts`.
Os gráficos de relatórios usam ECharts, os formulários usam vee-validate com Zod e o estilo vem do Tailwind CSS.
A qualidade é verificada por Vitest (`npm run test`), ESLint + oxlint (`npm run lint`), `vue-tsc --build` e testes E2E com Playwright em `frontend/e2e/`.
