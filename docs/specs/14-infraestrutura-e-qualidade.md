# Spec 14: Infraestrutura local e qualidade

| Campo | Valor |
|---|---|
| Status | Aprovada |
| Fase | F0 (base); cada fase acrescenta o que precisa |
| Depende de | Spec 00 |
| ADRs relacionados | ADR 2 (modelo em CPU), ADR 8 |

## 1. Objetivo
Subir o sistema inteiro do zero, numa máquina sem GPU, com um comando, e garantir por ferramentas automáticas (lint, análise estática, testes, invariantes) que nada quebra sem alguém ver.

## 2. Escopo
- **Dentro:** `docker-compose.yml`, Dockerfiles, `make setup`, `.env.example`, README de serviços, Pint, Larastan, Pest, ESLint, Prettier, `vue-tsc`, Vitest, Playwright, GitHub Actions, `invariantes:verificar`.
- **Fora:** implantação em produção (a v1 é só local). O MCP também é só local (Spec 12, Q12.4); hospedá-lo é observação da F7 (Spec 12 seção 13).

## 3. Atores e permissões
Desenvolvedor local e o CI.

## 4. Regras de negócio
**Serviços (`docker-compose.yml`)**
- **RN-01:** `postgres` (imagem oficial `postgres:19-bookworm`, volume persistente; extensão `unaccent` habilitada; sem pgvector, [ADR 6](../adr/0006-sem-rag.md)), `redis`, `ollama` (só CPU, volume para modelos, `cpus`/`mem_limit` vindos do `.env`), `backend` (PHP **8.5** com `php artisan serve` em dev; [Decisão] 8.5 e não 8.6, recém-lançado, porque as extensões PECL ainda não acompanham; extensões `pgsql`, `redis`, `intl`, `bcmath`, `imagick` com HEIC; pacote `poppler-utils`), `horizon` (supervisor `default` com N processos e supervisor `extracao` com **1** processo e timeout 300 s), `scheduler` (`php artisan schedule:work`), `frontend` (Vite dev server).
- **RN-02:** [Decisão] Tudo roda em containers. Motivo concreto: o PHP da sua máquina é 8.3 e o projeto exige 8.4+.
- **RN-03:** `make setup` (idempotente): copia `.env.example` → `.env` se não existir, gera `APP_KEY` e `CPF_HASH_KEY`, sobe os containers, instala dependências (Composer e npm), roda migrations e seeders, cria o admin de desenvolvimento (só em `APP_ENV=local`, credenciais impressas no terminal), baixa o modelo no Ollama (`ollama pull $OLLAMA_MODEL`). Outros alvos: `make up`, `make down`, `make test`, `make check` (roda a checagem completa), `make bench`.
- **RN-04:** README explica cada serviço em uma linha e lista portas.
- **RN-05:** Nunca vão para o git: `.env`, `storage/app/*` (exceto `.gitignore`), anexos, volumes e modelos do Ollama.

**Qualidade**
- **RN-06:** Backend: Laravel Pint (preset `laravel`); Larastan no **nível máximo** que passar sem `ignoreErrors` genérico (meta: `max`; cada exceção com comentário do porquê); Pest com cobertura das Actions ≥ 90% (driver PCOV no container de teste).
- **RN-07:** Frontend: ESLint (Vue + TS recomendados + regras das Specs 13 RN-02/RN-09), Prettier, `vue-tsc --build` sem erros (o `--noEmit` não confere nada com o tsconfig de referências), Vitest.
- **RN-08:** `php artisan invariantes:verificar`: uma consulta por invariante verificável no banco (I1, I3, I4, I5 via catálogo de colunas, I6 via duplicidades, I7 via hash dos snapshots); imprime cada uma com OK/FALHOU e quantas linhas; exit ≠ 0 se alguma falhar. I2, I8, I9, I10 são garantidas por testes (o comando lista isso na saída para não parecer esquecido).
- **RN-09:** CI (GitHub Actions) em todo push e PR: job backend (Postgres e Redis como services; Pint, Larastan, Pest, `invariantes:verificar`), job frontend (lint, `vue-tsc`, Vitest), job E2E (Playwright, ao fim de cada fase e quando a tela de revisão mudar; no CI, em PR para `main`). O E2E roda na imagem oficial do Playwright (serviço `e2e` do compose, perfil `e2e`), só com Chromium, para não exigir bibliotecas do navegador na máquina de quem desenvolve. Ollama **não** roda no CI; testes usam `Http::fake()`.
- **RN-10:** Regra estática contra `float` em dinheiro: teste de arquitetura do Pest (`arch()`) proíbe `float` em `app/Actions`, `app/Reports`, `app/Data` e Models com dinheiro.

**Dependências novas** (exigência do CLAUDE.md: qual, por quê, alternativa descartada)
- **RN-11:** Backend: `laravel/sanctum` (auth SPA; alternativa: Passport, pesado para SPA), `laravel/horizon` (painel e supervisores por fila; alternativa: `queue:work` puro, sem visão da fila), `laravel/mcp` (decisão do PROMPT), ~~`laravel/passport`~~ (fora da v1 pela Q12.4: o MCP é local com token fixo; volta se o MCP for hospedado, Spec 12 seção 13), `brick/money` (dinheiro sem float; alternativa: centavos inteiros à mão, mais propenso a erro em divisões e somas), `spatie/laravel-activitylog` (auditoria; alternativa: tabela própria), `intervention/image` v3 com driver Imagick (normalização; alternativa: Imagick direto, API mais verbosa), `pestphp/pest`, `larastan/larastan`, `laravel/pint` (dev).
- **RN-12:** Frontend: as da Spec 13 RN-01.

## 5. Invariantes envolvidas
Todas, via RN-08 e RN-10.

## 6. Modelo de dados
Nenhum. Sessões ficam no **Redis** (`SESSION_DRIVER=redis`); se o Redis cair, todos são deslogados, o que é aceitável em dev.

**Git:** na F0, `git init` com branch `main` e repositório **privado** no GitHub (`gh repo create --private`, com o comando mostrado e confirmado antes). Fluxo de branches e commits pela skill `gitroute`. Fuso `America/Sao_Paulo` em `config/app.php`; Postgres com `timezone = 'America/Sao_Paulo'` na conexão.

## 7. Contratos
- Portas em dev: API 8000, Vite 5173, Postgres 5432, Redis 6379, Ollama **11435** no host (11434 dentro da rede do compose; o padrão evita conflito com outro Ollama instalado na máquina), Horizon em `/horizon` (só admin).
- Variáveis no `.env.example` todas comentadas.

## 8. Interface
Painel do Horizon (só admin, via gate).

## 9. Casos de borda e modos de falha
- WSL2 com pouca memória → o README mostra como ajustar `.wslconfig` e os limites do Ollama.
- Primeira execução baixa o modelo (pode levar minutos) → `make setup` mostra progresso e não falha se o download for interrompido (pode rodar de novo).
- Porta ocupada → variáveis `*_PORT` no `.env`.

## 10. Critérios de aceite
- **RN-03:** Dada uma máquina limpa só com Docker e make, quando roda `make setup`, então todos os serviços sobem saudáveis, o login funciona e o modelo está baixado.
- **RN-08:** Dado um banco com um lançamento `APROVADO` sem `aprovado_por` inserido à força (com o `CHECK` desligado só no teste), quando roda `invariantes:verificar`, então exit 1 e a linha I1 mostra FALHOU.
- **RN-09:** Dado um push, então o CI roda os jobs e fica verde.
- **RN-10:** Dada uma propriedade `float $valor` numa Action, então o teste de arquitetura falha.

## 11. Testes planejados
- Teste do próprio comando `invariantes:verificar` (cada invariante quebrada à força).
- Testes de arquitetura (Pest `arch()`): camadas, `declare(strict_types=1)`, sem `float` em dinheiro, Controllers sem regra de negócio (não acessam Model para escrita).
- CI como teste de "máquina limpa".

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q14.1:** sem produção na v1; tudo local.
- **Q14.2:** cobertura ≥ 90% nas Actions.
- **Q14.3:** `intervention/image` com Imagick.
- **Q14.4:** sessões no Redis.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Sem `zbar-tools` (QR removido); `laravel/passport`; git/GitHub privado; Q14.1–Q14.4 decididas | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F0: implementados compose, Dockerfile, `make setup`, Pint, Larastan (max), Pest, CI. Ajustes: PHP 8.5, porta do Ollama 11435, E2E em container. `invariantes:verificar` fica para a F1 | Implementação da F0 |
| 2026-12-13 | F1: `invariantes:verificar` implementado (I1, I3, I4, I5; I6 e I7 listadas para F3/F5) e ligado ao `make check` e ao CI; `brick/money` e `spatie/laravel-activitylog` instalados; RN-10 com teste que lê os tokens do PHP (o `arch()` do Pest não enxerga tipos) | Implementação da F1 |
| 2026-12-13 | Q12.4: sem `laravel/passport` na v1; porta da API publicada só em 127.0.0.1 a partir da F6 (Spec 12 RN-03a) | Resposta do usuário |
| 2026-12-16 | RN-01: imagem `pgvector/pgvector:0.8.7-pg19` → `postgres:19-bookworm` (mesmo Postgres e mesma base Debian 12, então o volume existente continua valendo) | Sem RAG (ADR 6, Spec 15 removida) |
| 2026-12-13 | Exemplo do `invariantes:verificar` sem rateio (ADR 12). Status → Em revisão | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Status → Aprovada (mudança de escopo, ADR 12) | Aprovação explícita do usuário |
