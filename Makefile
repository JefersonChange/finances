# O QUE É: atalhos para o dia a dia. Rode `make` (ou `make ajuda`) para ver a lista.
# POR QUE EXISTE: [Spec 14 RN-03] `make setup` sobe tudo do zero numa máquina só com Docker e make.
# CONCEITOS: cada alvo é uma receita de comandos; `.PHONY` diz que o alvo não é um arquivo.
# VEJA TAMBÉM: README.md (seção "Como subir"), docker-compose.yml.

SHELL := /bin/bash
COMPOSE := docker compose
# Comandos PHP rodam no container (o PHP da sua máquina pode ser de outra versão).
ARTISAN := $(COMPOSE) exec -T backend php artisan
PHP_RUN := $(COMPOSE) run --rm --no-deps backend
NODE_RUN := $(COMPOSE) run --rm --no-deps frontend

.DEFAULT_GOAL := ajuda
# Pasta padrão do `make benchmark` (relativa ao backend, dentro do container).
PASTA ?= tests/fixtures/benchmark
.PHONY: ajuda setup up down logs migrate seed test test-backend test-frontend lint check invariantes e2e shell modelo benchmark mcp-token mcp-stdio

ajuda: ## Lista os alvos disponíveis
	@grep -E '^[a-z-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  make %-15s %s\n", $$1, $$2}'

setup: ## Sobe tudo do zero: .env, dependências, banco, seed e modelo do Ollama (idempotente)
	@test -f .env || { cp .env.example .env && echo "Criado .env"; }
	@sed -i "s/^UID=.*/UID=$$(id -u)/; s/^GID=.*/GID=$$(id -g)/" .env
	@test -f backend/.env || { cp backend/.env.example backend/.env && echo "Criado backend/.env"; }
	$(COMPOSE) build backend
	$(PHP_RUN) composer install --no-interaction
	$(NODE_RUN) npm ci --no-fund --no-audit
	@# A chave só é gerada se estiver vazia: rodar o setup de novo não invalida as sessões.
	@grep -q '^APP_KEY=base64:' backend/.env || $(PHP_RUN) php artisan key:generate --force
	$(COMPOSE) up -d --wait postgres redis
	$(COMPOSE) up -d
	$(ARTISAN) migrate --force
	$(ARTISAN) db:seed --force
	@$(MAKE) --no-print-directory modelo
	@echo ""
	@echo "Pronto. Front: http://localhost:$${FRONTEND_PORT:-5173}  API: http://localhost:$${BACKEND_PORT:-8000}"

modelo: ## Baixa o modelo do Ollama definido em OLLAMA_MODEL (pode levar alguns minutos)
	@modelo=$$(grep '^OLLAMA_MODEL=' .env | cut -d= -f2); \
	echo "Baixando o modelo $$modelo no Ollama (só na primeira vez)..."; \
	$(COMPOSE) exec -T ollama ollama pull $$modelo || \
		echo "AVISO: não foi possível baixar o modelo agora. Rode 'make modelo' depois. O resto do sistema funciona."

benchmark: ## Mede a extração no conjunto sintético (Spec 07 RN-14); outra pasta: make benchmark PASTA=/caminho
	$(ARTISAN) extracao:benchmark $(PASTA)

up: ## Sobe os serviços
	$(COMPOSE) up -d

down: ## Para os serviços (os dados ficam nos volumes)
	$(COMPOSE) down

logs: ## Acompanha os logs de todos os serviços
	$(COMPOSE) logs -f

migrate: ## Roda as migrations pendentes
	$(ARTISAN) migrate

seed: ## Cria os usuários e dados FICTÍCIOS de desenvolvimento
	$(ARTISAN) db:seed

mcp-token: ## Gera (ou troca) o token do MCP local: mostra UMA vez e grava só o hash no .env (Spec 12)
	$(ARTISAN) mcp:gerar-token

mcp-stdio: ## Servidor MCP por stdio, para clientes que não falam HTTP (Spec 12, Q12.2)
	$(ARTISAN) mcp:start finances

shell: ## Abre um terminal no container do backend
	$(COMPOSE) exec backend bash

test-backend: ## Testes do backend (Pest)
	$(ARTISAN) test

test-frontend: ## Testes do frontend (Vitest)
	$(NODE_RUN) npx vitest run

test: test-backend test-frontend ## Todos os testes (sem E2E)

lint: ## Pint + PHPStan + ESLint + vue-tsc
	$(PHP_RUN) ./vendor/bin/pint --test
	$(PHP_RUN) ./vendor/bin/phpstan analyse --no-progress --memory-limit=1G
	$(NODE_RUN) npm run lint
	$(NODE_RUN) npx vue-tsc --build

check: lint test invariantes ## Checagem completa exigida antes de dizer "terminei" (CLAUDE.md)

invariantes: ## Confere as invariantes no banco de desenvolvimento (Spec 14 RN-08)
	$(ARTISAN) invariantes:verificar

e2e: ## Testes ponta a ponta (Playwright em container; precisa do `make up` + `make seed`)
	$(COMPOSE) run --rm e2e
