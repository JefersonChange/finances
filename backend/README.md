# backend/ (Laravel 13, PHP 8.5)

API REST (`/api/v1`) e, a partir da F6, o servidor MCP. Roda em container (`docker compose`), não na sua máquina.

- Arquitetura e pastas: [docs/backend/ARQUITETURA.md](../docs/backend/ARQUITETURA.md)
- Rodar um comando: `docker compose exec backend php artisan <comando>`
- Testes: `make test-backend` (Pest, no banco `finances_testing`)
