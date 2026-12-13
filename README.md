# Finances: investimento e retorno por funcionário

Sistema que responde **quanto cada funcionário custa e quanto traz de retorno**. A pessoa cadastra o lançamento (escolhe se é gasto ou retorno), anexa comprovantes (NF-e, cupom, PDF, foto), confere a extração fiscal e aprova o lançamento. Relatórios mensais de ROI. Um modelo de IA externo pode fazer perguntas pelo **MCP**, mas os números sempre vêm do banco (SQL). O modelo **não** classifica tipo de lançamento ([ADR 11](docs/adr/0011-documento-anexo-do-lancamento.md)).

O código também é **material de estudo**: todo arquivo explica o que é e por que existe.

> Estado atual: **Fase F4 (Modelo local)**: envio de comprovantes (XML de NF-e, PDF, fotos), fila com status ao vivo, extração em cascata (XML → texto do PDF → modelo de visão local `glm-ocr` em CPU, via Ollama) e revisão lado a lado que cria os lançamentos aprovados por uma pessoa. Fases em [docs/specs/SPECS.md](docs/specs/SPECS.md).

## Como subir (máquina limpa, sem GPU)

Pré-requisitos: **Docker** (com Compose) e **make**. Não precisa de PHP nem Node instalados para rodar o sistema.

```bash
make setup     # .env, dependências, banco, usuários de dev e modelo do Ollama (~3 GB na 1ª vez)
```

Abra http://localhost:5173 e entre com um dos usuários **fictícios** de desenvolvimento (senha `senha-dev-123`). O seed também cria tipos, funcionários (sobrenome "Exemplo", CPFs gerados) e lançamentos fictícios, todos como **rascunho**:

| E-mail | Papel |
|---|---|
| `admin@finances.local` | admin |
| `revisor@finances.local` | revisor |
| `consulta@finances.local` | consulta |

Fora do desenvolvimento, crie o primeiro admin com `docker compose exec backend php artisan usuarios:criar-admin`.

## Serviços

| Serviço | Porta (padrão) | Para que serve |
|---|---|---|
| `postgres` | 5432 | Banco (imagem pgvector: a extensão fica disponível, sem uso na v1) |
| `redis` | 6379 | Fila, cache e sessões |
| `ollama` | 11435 | Modelo de IA local, só CPU, para extrair dados de documentos (F4) |
| `backend` | 8000 | API Laravel (`/api/v1`) |
| `horizon` | — | Workers da fila (`default` e `extracao` com 1 processo). Painel em `/horizon` (admin) |
| `scheduler` | — | Comandos agendados (ex.: recorrências, F5) |
| `frontend` | 5173 | SPA Vue (Vite), com proxy de `/api` para o backend |

Portas e limites de CPU/memória do Ollama ficam no `.env` da raiz. Se uma porta estiver ocupada, troque-a lá.

## Comandos do dia a dia

```bash
make up | make down | make logs
make check        # lint + análise estática + testes + invariantes (rode antes de dizer "terminei")
make invariantes  # confere as invariantes I1–I10 no banco de desenvolvimento
make e2e          # testes ponta a ponta (Playwright em container)
make modelo       # (re)baixa o modelo do Ollama
make benchmark    # mede acerto e tempo da extração (obrigatório antes de trocar OLLAMA_MODEL)
make ajuda        # todos os alvos
```

## Mapa da documentação

| Onde | O quê |
|---|---|
| [PROMPT.md](PROMPT.md) | Especificação original do projeto |
| [docs/specs/](docs/specs/SPECS.md) | **Specs**: o contrato do que é construído, por área, com regras numeradas (RN) |
| [docs/adr/](docs/adr/) | Decisões técnicas e por quê (inclui [ADR 11](docs/adr/0011-documento-anexo-do-lancamento.md): documento é anexo) |
| [docs/glossario.md](docs/glossario.md) | Termos do domínio: lançamento, rateio, competência... |
| [docs/backend/ARQUITETURA.md](docs/backend/ARQUITETURA.md) | Camadas do Laravel e onde cada coisa vai |
| [docs/frontend/ARQUITETURA.md](docs/frontend/ARQUITETURA.md) | Camadas do Vue e regras de dependência |

## Roteiro de estudo (iniciantes)

Versão da F0; o roteiro completo chega na F7.

1. [docs/specs/00-visao-geral.md](docs/specs/00-visao-geral.md) e o [glossário](docs/glossario.md).
2. [ADR 1](docs/adr/0001-proposta-vs-fato.md): por que tudo começa como rascunho.
3. Login no backend, nesta ordem: `backend/routes/api.php` → `app/Http/Controllers/Api/V1/AuthController.php` → `app/Http/Requests/Auth/LoginRequest.php` → `app/Actions/Auth/AutenticarUsuario.php` → `tests/Feature/Auth/LoginTest.php`.
4. [ADR 8](docs/adr/0008-spa-sanctum-cookie.md): sessão por cookie e CSRF.
5. Login no front: `frontend/src/main.ts` → `router/index.ts` → `views/LoginView.vue` → `stores/auth.ts` → `services/api/cliente.ts`.
6. Domínio (F1): [Spec 04](docs/specs/04-lancamentos-e-rateio.md) → `backend/app/Actions/Lancamentos/CriarRascunhoLancamento.php` → `AprovarLancamento.php` → `database/migrations/*_create_lancamentos_table.php` (as constraints) → `tests/Feature/Lancamentos/TransicoesDeStatusTest.php`.
7. Front base (F2): [ADR 10](docs/adr/0010-componentes-base-proprios.md) → `frontend/src/utils/dinheiro.ts` (dinheiro sem float) → `components/base/MoneyInput.vue` → `components/base/BaseDataTable.vue` (genérico + scoped slots) → `components/lancamentos/RateioEditor.vue` → `views/lancamentos/LancamentoFormView.vue` → `e2e/dominio.spec.ts`.
8. Documentos (F3): [ADR 4](docs/adr/0004-extracao-em-cascata.md) e [ADR 11](docs/adr/0011-documento-anexo-do-lancamento.md) (alvo: anexo do lançamento; o código da F3 ainda cria lançamento ao conferir o documento) → `backend/app/Actions/Documentos/DocumentoStateMachine.php` → `backend/app/Extracao/OrquestradorExtracao.php` → `backend/app/Extracao/Extratores/NfeXmlExtractor.php` → `backend/app/Actions/Revisao/AprovarDocumento.php` → `frontend/src/views/documentos/RevisaoView.vue`.
9. Modelo local (F4): [ADR 2](docs/adr/0002-modelo-local-cpu.md) → `backend/config/extracao.php` → `backend/app/Extracao/Ollama/OllamaClient.php` → `backend/app/Extracao/Extratores/LocalVisionExtractor.php` (prompt fixo, schema, tentativas) → `backend/tests/Feature/Extracao/LocalVisionExtractorTest.php` (`Http::fake`) → `php artisan extracao:benchmark tests/fixtures/benchmark`.
10. `grep -rn "\[Invariante I" backend` mostra onde cada invariante é protegida.
11. `grep -rn "\[Vue\]" frontend/src` e `grep -rn "\[Laravel\]" backend/app` para ver cada conceito num uso real.

## Problemas comuns

- **Porta ocupada** (ex.: outro Ollama na 11434): mude `*_PORT` no `.env` da raiz e rode `make up`.
- **WSL com pouca memória**: aumente `memory` no `%UserProfile%\.wslconfig` ou reduza `OLLAMA_MEM_LIMIT`.
- **Download do modelo falhou**: o resto funciona; rode `make modelo` depois.
- **Foto em `FALHA` com `MODELO_INDISPONIVEL`**: o Ollama está parado ou o modelo não foi baixado. Rode `make modelo` e depois clique em "Reprocessar" na fila. Para desligar o modelo, deixe `OLLAMA_MODEL=` vazio no `backend/.env`; as fotos passam a ir direto para revisão manual.
- **Guarde `backend/.env`**: a `APP_KEY` cifra os CPFs e a `CPF_HASH_KEY` gera o hash de busca. Perder uma delas deixa os CPFs ilegíveis.
