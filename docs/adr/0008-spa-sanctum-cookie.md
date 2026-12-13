# ADR 8: SPA separada com Sanctum (cookie) em vez de Inertia

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-12 |
| Specs | 01, 13, 14 |

## Contexto
O frontend é Vue 3 e o backend é Laravel. Era preciso decidir (1) como os dois se juntam e (2) como o navegador prova quem é o usuário em cada requisição.

## Decisão
1. **SPA separada** em `frontend/` (Vite), conversando com a API REST em `/api/v1`.
2. **Laravel Sanctum no modo SPA**: depois do login, a sessão vive num **cookie `HttpOnly`** emitido pelo Laravel; mudanças de estado exigem o token CSRF (`GET /sanctum/csrf-cookie` → cabeçalho `X-XSRF-TOKEN`).
3. Em desenvolvimento, o **proxy do Vite** repassa `/api` e `/sanctum` para o Laravel. Para o navegador, front e API são a mesma origem: sem CORS e sem configurar domínio de cookie.

```mermaid
sequenceDiagram
    participant N as Navegador (localhost:5173)
    participant V as Vite (proxy)
    participant L as Laravel (backend:8000)
    N->>V: GET /sanctum/csrf-cookie
    V->>L: repassa
    L-->>N: cookie XSRF-TOKEN
    N->>V: POST /api/v1/login + X-XSRF-TOKEN
    V->>L: repassa
    L-->>N: 200 {usuario} + cookie de sessão HttpOnly
    N->>V: GET /api/v1/me (cookie vai sozinho)
    V->>L: repassa
    L-->>N: 200 {usuario}
```

## Alternativas consideradas
- **Inertia.js.** Descartada: junta front e back num projeto só e esconde a fronteira de API. O objetivo didático pede uma API explícita, que também é a mesma usada como base pelo MCP.
- **Token (Bearer) guardado no `localStorage`.** Descartada: qualquer script que rode na página (uma dependência comprometida, um XSS) lê o `localStorage` e leva o token. Um cookie `HttpOnly` não pode ser lido por JavaScript. O custo é precisar de CSRF, que o Sanctum já resolve.
- **CORS com front e API em portas diferentes, sem proxy.** Descartada para o dev: exige `SESSION_DOMAIN`, `supports_credentials` e `SameSite` bem ajustados, e é uma fonte comum de "login não funciona" para iniciantes.

## Consequências
- O E2E de login (`frontend/e2e/login.spec.ts`) confere que o cookie de sessão é `HttpOnly` e que nenhuma credencial fica no `localStorage`.
- O CSRF é desligado pelo Laravel nos testes de backend; por isso ele é provado no E2E e foi conferido à mão (419 sem token).
- Clientes MCP não usam este mecanismo: eles autenticam por OAuth (Spec 12).
- Em produção (fora da v1), front e API precisariam ficar no mesmo domínio (ou subdomínios com `SESSION_DOMAIN`) para o cookie continuar funcionando.
