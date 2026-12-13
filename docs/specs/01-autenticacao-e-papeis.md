# Spec 01: Autenticação, papéis e auditoria

| Campo | Valor |
|---|---|
| Status | Aprovada |
| Fase | F0 (login), F1 (Policies e auditoria) |
| Depende de | Spec 00 |
| ADRs relacionados | ADR 8 (SPA com Sanctum cookie) |

## 1. Objetivo
Garantir que só pessoas autorizadas entram no sistema, que cada papel só faz o que pode e que toda ação importante fica registrada (quem, o quê, quando).

## 2. Escopo
- **Dentro:** login/logout via Sanctum SPA (cookie + CSRF), papéis `admin`/`revisor`/`consulta`, matriz de permissões, Policies, gestão de usuários pelo admin, trilha de auditoria e sua tela.
- **Fora:** tokens de clientes MCP (Spec 12), cadastro público (não existe), login social, 2FA.

## 3. Atores e permissões
Matriz oficial. Toda Policy do backend e todo `meta.papeis` de rota do front seguem esta tabela.

| Ação | admin | revisor | consulta |
|---|---|---|---|
| Ver dashboard, relatórios, listas | ✅ | ✅ | ✅ |
| CRUD de itens | ✅ | ❌ (lê) | ❌ (lê) |
| CRUD de tipos de lançamento | ✅ | ❌ (lê) | ❌ (lê) |
| Criar/editar rascunho de lançamento | ✅ | ✅ | ❌ |
| Aprovar/rejeitar lançamento ou documento (inclusive o que a própria pessoa criou) | ✅ | ✅ | ❌ |
| Desaprovar lançamento de mês aberto (Spec 04) | ✅ | ❌ | ❌ |
| Reabrir documento rejeitado (Spec 05) | ✅ | ❌ | ❌ |
| Ver valores de lançamentos | ✅ | ✅ | ✅ |
| Abrir arquivo do comprovante | ✅ | ✅ | ❌ (só vê o status na fila) |
| Enviar comprovante no cadastro (e anexos extras no rascunho) | ✅ | ✅ | ❌ |
| CRUD de recorrências | ✅ | ❌ (lê) | ❌ (lê) |
| Fechar mês | ✅ | ❌ | ❌ |
| Gerenciar usuários | ✅ | ❌ | ❌ |
| Gerar/trocar o token MCP | quem administra a máquina, pelo comando `mcp:gerar-token` (Spec 12 RN-03b); não é uma permissão da aplicação | | |
| Ver auditoria | ✅ | ❌ | ❌ |

## 4. Regras de negócio
- **RN-01:** Login por e-mail e senha. Sessão por cookie `HttpOnly` emitido pelo Sanctum; o front nunca guarda token em `localStorage` ([ADR 8](../adr/0008-spa-sanctum-cookie.md)).
- **RN-02:** Antes do login, o front chama `GET /sanctum/csrf-cookie`. Requisições que mudam estado sem CSRF válido recebem 419.
- **RN-03:** Não existe cadastro público. Só `admin` cria usuários. O primeiro admin é criado pelo comando `php artisan usuarios:criar-admin` (interativo, sem senha em argumento para não ficar no histórico do shell).
- **RN-04:** Cada usuário tem exatamente um papel (`PapelUsuario` Enum: `admin`, `revisor`, `consulta`).
- **RN-05:** Toda autorização passa por Policy (backend). O front esconde botões por papel só por conforto; quem decide é o backend (403).
- **RN-06:** Usuário desativado (`ativo = false`) não consegue logar e suas sessões são revogadas na hora; se ele for o usuário do MCP, o MCP recusa as chamadas (Spec 12 RN-03c).
- **RN-07:** O sistema não deixa desativar ou rebaixar o **último admin ativo** (409).
- **RN-08:** Limite de tentativas de login: 5 por minuto por e-mail + IP (429).
- **RN-09:** Auditoria registra: login, logout, falha de login, criação/edição/exclusão de item, tipo e usuário; criação, aprovação, rejeição e ajuste de lançamento; envio, aprovação e rejeição de documento; fechamento de mês; geração de token MCP (`mcp.token_gerado`, sem o token). Cada registro tem `causer` (usuário), ação, alvo, antes/depois (sem CPF e sem conteúdo de documento) e `created_at` (`timestamptz`).
- **RN-10:** Registros de auditoria não podem ser editados nem apagados pela aplicação (não existe rota para isso).
- **RN-11:** Valores antes/depois gravados na auditoria passam pelo `PiiMasker` (Spec 11).
- **RN-12:** Não existe "esqueci a senha" na v1 (não há servidor de e-mail). O admin redefine a senha de um usuário na tela de Usuários; a redefinição é auditada.
- **RN-13:** Quem criou um rascunho pode aprová-lo. A auditoria registra criador e aprovador, então dá para ver quando foram a mesma pessoa.

## 5. Invariantes envolvidas
- **I1** depende desta spec: `aprovado_por` é sempre o usuário autenticado que clicou em aprovar, nunca o sistema.
- **I2**: o MCP age com o papel do usuário de `MCP_USUARIO_EMAIL`, mas as tools MCP não expõem aprovação (Spec 12).

## 6. Modelo de dados
- `users`: `id`, `name`, `email UNIQUE`, `password`, `papel` (string + `CHECK papel IN ('admin','revisor','consulta')` — protege contra papel inválido gravado por SQL direto), `ativo BOOLEAN DEFAULT true`, `remember_token`, `created_at/updated_at timestamptz`.
- `auditoria`: tabela do `spatie/laravel-activitylog` renomeada para `auditoria` (config `activitylog.table_name`). Dependência nova, justificativa: pacote padrão de mercado, já traz `causer`, `subject` e `properties` JSON; alternativa descartada: tabela própria + Observers (mais código para manter, mesmo resultado).
- `sessions`: driver `database` (ou `redis`, Q14) do Laravel.

## 7. Contratos
- **API:**
  - `GET /sanctum/csrf-cookie` → 204.
  - `POST /api/v1/login` `{email, password}` → 200 `UsuarioResource` · 422 credenciais inválidas · 429 limite.
  - `POST /api/v1/logout` → 204.
  - `GET /api/v1/me` → 200 `{id, name, email, papel}` · 401.
  - `GET|POST /api/v1/usuarios`, `PATCH /api/v1/usuarios/{id}` (admin) → 403 para outros papéis; 409 em RN-07.
  - `GET /api/v1/auditoria?causer=&acao=&alvo_tipo=&de=&ate=&page=` (admin), paginado.
- **MCP:** nenhuma tool.
- **Eventos/Jobs:** nenhum.

## 8. Interface
- **Login** (`AuthLayout`): e-mail, senha, botão Entrar. Estados: inicial; enviando (botão desabilitado com spinner); erro 422 (mensagem no campo); erro 429 ("Muitas tentativas, aguarde 1 minuto"); sucesso (redireciona para a rota pedida antes ou Dashboard).
- **Usuários** (admin): lista + modal de criar/editar. Estados: vazio, carregando, erro, sem permissão (403 → página "Sem permissão").
- **Auditoria** (admin): `BaseDataTable` com filtros por usuário, ação e período. Estados: vazio ("Nenhum registro no período"), carregando, erro.
- Recursos do Vue: guard global do router lendo `meta.papeis`; `useAuthStore` (Pinia setup store).

## 9. Casos de borda e modos de falha
- Sessão expirada no meio do uso → API responde 401 → interceptor do Axios leva ao login guardando a rota atual.
- CSRF expirado → 419 → o front busca novo cookie CSRF e repete a requisição **uma** vez.
- Front e API em portas diferentes no dev → `SANCTUM_STATEFUL_DOMAINS` e `SESSION_DOMAIN` configurados; documentado no README.

## 10. Critérios de aceite
- **RN-01:** Dado um usuário ativo, quando faz login com a senha certa, então recebe 200 e o cookie de sessão, e nenhum token aparece no corpo da resposta.
- **RN-03:** Dado um visitante, quando chama `POST /api/v1/usuarios` sem sessão, então recebe 401; dado um `revisor`, então recebe 403.
- **RN-05:** Dado um `consulta`, quando tenta `POST /api/v1/lancamentos`, então recebe 403.
- **RN-06:** Dado um usuário logado, quando o admin o desativa, então a próxima requisição dele recebe 401.
- **RN-07:** Dado um único admin ativo, quando tenta se rebaixar para `revisor`, então recebe 409.
- **Matriz:** Dado um `revisor`, quando tenta `POST /api/v1/itens`, então recebe 403; quando lista os itens, então recebe 200.
- **Matriz:** Dado um `consulta`, quando pede a URL do arquivo de um documento, então recebe 403.
- **RN-08:** Dado 5 falhas de login em 1 minuto, quando tenta a sexta, então recebe 429.
- **RN-09:** Dado um revisor, quando aprova um lançamento, então existe um registro de auditoria com `causer = revisor` e ação `lancamento.aprovado`.

## 11. Testes planejados
- Feature (Pest): login ok, senha errada, rate limit, logout, `/me`, usuário desativado, último admin.
- Feature: uma Policy por recurso × papel (dataset Pest com a matriz da seção 3).
- Feature: auditoria gravada nas ações da RN-09 e sem CPF.
- Vitest: guard do router redireciona sem sessão e bloqueia papel errado.
- E2E: login e logout.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q01.1:** só `admin` cria e edita itens e tipos; `revisor` só lê.
- **Q01.2:** ~~só admin vê CPF completo~~ (sem efeito: itens não têm CPF). Texto original: só `admin` vê o CPF completo; os outros papéis veem `***.456.789-**`.
- **Q01.3:** `consulta` vê todos os valores que os relatórios e listas mostram, sem exceção.
- **Q01.4:** sem "esqueci a senha" na v1 (RN-12).
- **Q01.5:** quem cria pode aprovar, e isso fica auditado (RN-13).
- **Q05.4** (decidida na Spec 05, reflete aqui): `consulta` não abre os arquivos dos comprovantes.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Matriz fechada (Q01.1–Q01.5, Q05.4); RN-12 e RN-13; desaprovar e reabrir só para admin | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F0: RN-01 a RN-04, RN-06 e RN-08 implementadas e testadas (Pest + E2E). Policies, gestão de usuários, auditoria e tela de Auditoria ficam para a F1 | Implementação da F0 |
| 2026-12-13 | F1: Policies (matriz inteira testada por dataset), API de usuários (último admin 409, desativar → 401, redefinir senha) e auditoria (tabela `auditoria`, eventos `recurso.acao`, chaves sensíveis removidas, sem edição/exclusão). `/me` mantém `{id, name, email, papel}`; a lista de usuários usa `UsuarioAdminResource` (com `ativo`). PiiMasker em texto livre (RN-11) e telas ficam para F6/F2 | Implementação da F1 |
| 2026-12-13 | Token MCP: sai da matriz como permissão de papel; passa a ser configurado no `.env` (Spec 12, Q12.4) | Resposta do usuário |
| 2026-12-13 | Matriz: funcionários → itens; linha de CPF removida; auditoria sem recorrência (ADR 12). Status → Em revisão | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Status → Aprovada (mudança de escopo, ADR 12) | Aprovação explícita do usuário |
