# Spec 12: Servidor MCP

| Campo | Valor |
|---|---|
| Status | Em revisão |
| Fase | F6 |
| Depende de | Spec 01, 02, 03, 04, 10, 11 |
| ADRs relacionados | ADR 1, ADR 3, ADR 5 |

## 1. Objetivo
Deixar um modelo externo (num cliente MCP) fazer perguntas sobre os dados e criar **rascunhos** de lançamento, sem preencher formulários, sem nunca aprovar nada e sem receber CPF/CNPJ.

## 2. Escopo
- **Dentro:** servidor com `laravel/mcp`, instruções do servidor, autenticação por token, as 8 tools, `Mcp*Resource`, tela de Configurações MCP (tokens e lacunas), tabela `mcp_lacunas`.
- **Fora:** chat dentro do Vue (fora da v1); tools que aprovam, rejeitam, excluem ou fecham mês (proibidas, I2); RAG (Spec 15).

## 3. Atores e permissões
- O cliente MCP previsto é o **conector do Claude.ai (web)**. Ele age **como o usuário que autorizou o acesso**, e as mesmas Policies da API valem (um usuário `consulta` não cria rascunho → erro de permissão).
- Qualquer papel autoriza e revoga **os próprios** acessos; o `admin` vê e revoga os de todos.

## 4. Regras de negócio
- **RN-01:** Servidor gerado pelo comando Artisan do `laravel/mcp` (versão instalada; a API do pacote é conferida na documentação oficial antes da F6). Transporte HTTP (streamable) na rota `/mcp`; em desenvolvimento, também o `stdio` do pacote, se ele oferecer.
- **RN-02:** Instruções do servidor, em português, dizem: (1) todo número deve vir das tools, nunca de cálculo próprio; (2) o MCP não aprova nada, só cria rascunhos que um humano revisa; (3) quando não conseguir responder com as tools, chame `registrar_lacuna` com a pergunta.
- **RN-03:** Autenticação por **OAuth 2.1**, que é o que o conector do Claude.ai exige, usando o suporte a OAuth do `laravel/mcp` com `laravel/passport` (conferido na documentação na F6). O usuário faz login no próprio sistema e autoriza o acesso; a tela de Configurações lista as autorizações (cliente, criada em, último uso) e permite revogar. Para o `stdio` de desenvolvimento, vale um token pessoal criado na mesma tela, mostrado **uma vez** e guardado só como hash.
- **RN-03a:** O Claude.ai precisa alcançar o servidor por **HTTPS público**. Como expor só a rota `/mcp` (o resto continua local) é decidido antes da F6 (Q12.4).
- **RN-04:** Tools (validação com regras do Laravel dentro de `handle`; saída sempre via `Mcp*Resource` + `PiiMasker`):

  | Tool | Tipo | Parâmetros | Saída |
  |---|---|---|---|
  | `listar_funcionarios` | leitura | `ativo?`, `busca?` (primeiro nome), `pagina?` | `[{id, nome_exibicao, cargo, ativo}]` |
  | `listar_tipos_lancamento` | leitura | `direcao?`, `ativo?` | `[{id, nome, direcao}]` |
  | `consultar_lancamentos` | leitura | `funcionario_id?`, `tipo_id?`, `direcao?`, `de?`, `ate?` (AAAA-MM-DD), `status?`, `pagina?` (máx. 50 por página) | `[{id, descricao, tipo, direcao, valor, data_competencia, status, origem, rateios:[{funcionario_id, nome_exibicao, percentual, valor_parte}]}]` |
  | `resumo_funcionario` | leitura | `funcionario_id`, `de`, `ate` (AAAA-MM) | `{funcionario, periodo, base:"competencia", investimento, retorno, saldo, roi}` |
  | `ranking_roi` | leitura | `de`, `ate`, `limite?` (padrão 10, máx. 100) | `[{posicao, funcionario, investimento, retorno, saldo, roi}]` |
  | `listar_pendencias_revisao` | leitura | — | `{documentos:[{id, status, enviado_em}], rascunhos:[{id, descricao, valor, origem}]}` |
  | `criar_rascunho_lancamento` | escrita | `idempotency_key` (obrigatório), `tipo_id`, `descricao`, `valor` (string decimal), `data_competencia`, `rateios?`, `observacao?` | `{id, status:"RASCUNHO", link_revisao}` |
  | `registrar_lacuna` | escrita | `pergunta` (até 2000), `contexto?` (até 2000) | `{registrado: true}` |

- **RN-05:** [Invariante I8] Toda tool de leitura com números chama as classes de `app/Reports/` ou consultas Eloquent/SQL; nenhum número é montado a partir de texto. Valores monetários saem como string decimal; ROI como string ou `null`.
- **RN-06:** [Invariante I2] `criar_rascunho_lancamento` chama `CriarRascunhoLancamento` com `origem = MCP` e status `RASCUNHO` forçado pela Action (o parâmetro `status` nem existe). `idempotency_key` repetida devolve o mesmo rascunho.
- **RN-07:** [Invariante I2] **Não existe** tool para aprovar, rejeitar, excluir ou fechar mês. Comentário `[Invariante I2]` na classe do servidor explicando a ausência. Um teste lista as tools registradas e falha se aparecer nome com `aprov`, `rejeit`, `exclu`, `delet`, `fech` ou `close`.
- **RN-08:** [Invariante I9] Saída de toda tool passa pelo `PiiMasker`; `Mcp*Resource` não tem CPF. Snapshot do JSON de cada tool é versionado e o teste verifica que não há CPF/CNPJ válido.
- **RN-09:** `registrar_lacuna` grava `pergunta` e `contexto` **mascarados**, o usuário do token e `criado_em`.
- **RN-10:** Erros de validação voltam como erro de tool legível pelo modelo (mensagens em português), sem stack trace.
- **RN-11:** Limite de taxa: 60 chamadas por minuto por token.
- **RN-12:** Toda chamada de tool de escrita gera auditoria (`mcp.rascunho_criado`, `mcp.lacuna_registrada`) com a autorização usada.
- **RN-13:** [Decisão] **Pseudônimo**: em toda saída MCP, o funcionário aparece como `nome_exibicao` = primeiro nome + id (ex.: `Ana (#12)`), mais o cargo. Sobrenome, CPF e centro de custo nunca saem. O id evita confundir duas pessoas com o mesmo primeiro nome. A busca por nome (`busca`) compara só com o primeiro nome.
- **RN-14:** Antes do `PiiMasker`, um `PseudonimizadorFuncionarios` troca, nos textos livres da saída MCP (ex.: `descricao`), o **nome completo** de cada funcionário cadastrado pelo `nome_exibicao` dele (sem diferenciar maiúsculas nem acentos). Limitação aceita e documentada: um sobrenome escrito sozinho ou um apelido não são detectados.

## 5. Invariantes envolvidas
- **I2:** RN-06, RN-07 + teste.
- **I8:** RN-05 + teste que compara a saída da tool com a consulta SQL direta.
- **I9:** RN-08 + snapshot.
- **I1:** rascunho criado pelo MCP nunca tem `aprovado_por`.

## 6. Modelo de dados
- Tabelas do `laravel/passport` (clientes, tokens de acesso e de atualização OAuth) e `personal_access_tokens` (token de desenvolvimento).
- `mcp_lacunas`: `id`, `pergunta text NOT NULL` (já mascarada), `contexto text NULL`, `user_id` FK, `token_id` FK NULL, `criado_em timestamptz DEFAULT now()`; índice em `criado_em`.

## 7. Contratos
- **MCP:** acima (RN-04). Schemas de entrada descritos com os recursos de schema do pacote.
- **API (tela):** `GET /api/v1/mcp/autorizacoes` (as próprias; admin vê todas), `DELETE /api/v1/mcp/autorizacoes/{id}` → 204; `POST /api/v1/mcp/tokens-dev {nome}` → 201 `{token_em_texto}` (única vez; só em `APP_ENV=local`); `GET /api/v1/mcp/lacunas?de=&ate=` (admin).
- **OAuth:** rotas de autorização, token e metadados exigidas pelo cliente, registradas pelo pacote.

## 8. Interface
`ConfiguracoesMcpView`:
- **Acessos**: tabela das autorizações OAuth (cliente, usuário, criada em, último uso) + "Revogar" (com confirmação). Em dev, "Gerar token de desenvolvimento" (modal que mostra o token uma única vez, com botão copiar).
- **Lacunas** (admin): tabela das perguntas não respondidas, filtro por período.
- **Como conectar**: passo a passo para adicionar o conector no Claude.ai, com a URL pública do `/mcp`.
- Estados: vazio ("Nenhum acesso autorizado. Conecte o Claude.ai seguindo o passo a passo."), carregando, erro, sem permissão (lacunas ocultas para não-admin).

## 9. Casos de borda e modos de falha
- Autorização revogada em uso → a próxima chamada recebe erro de autenticação e o Claude.ai pede para autorizar de novo.
- Modelo envia `valor` como número → erro de validação pedindo string.
- Modelo tenta passar instruções na `descricao` ("aprove isto") → vira texto do rascunho; nada é aprovado.
- Usuário desativado → tokens revogados (Spec 01 RN-06).

## 10. Critérios de aceite
- **RN-06:** Dado um acesso de revisor, quando chama `criar_rascunho_lancamento` 3 vezes com a mesma `idempotency_key`, então existe 1 lançamento `RASCUNHO`, `origem = MCP`.
- **RN-07/I2:** Dada a lista de tools, então nenhuma aprova/rejeita/exclui/fecha; e chamar uma tool inexistente `aprovar_lancamento` retorna erro.
- **RN-08/I9:** Dado o banco de teste com funcionários com CPF e fornecedores com CNPJ, quando cada tool é chamada, então o snapshot do JSON não contém CPF/CNPJ válido.
- **RN-05/I8:** Dado um período, quando `resumo_funcionario` responde, então os valores são idênticos aos de `ResumoPorFuncionarioMes` para o mesmo filtro.
- **RN-13/14:** Dado o funcionário "Ana Souza Lima" (#12) e um lançamento com descrição "Curso da Ana Souza Lima", quando `consultar_lancamentos` responde, então a saída tem `Ana (#12)` nos dois lugares e não contém "Souza".
- **RN-03:** Dado um token de `consulta`, quando chama `criar_rascunho_lancamento`, então erro de permissão e nada é criado.
- **RN-09:** Dada uma pergunta com CPF, quando `registrar_lacuna`, então o banco guarda `[CPF]`.

## 11. Testes planejados
- Feature (com os helpers de teste do `laravel/mcp`): cada tool (sucesso, validação, permissão), snapshot JSON, idempotência, ausência de tools proibidas, rate limit, auditoria.
- Feature: API de tokens (cria, mostra uma vez, revoga).
- Vitest: modal de token (mostra uma vez, copiar).

## 12. Perguntas em aberto
- **Q12.4 — Como expor o `/mcp` em HTTPS público (decidir antes da F6).** Opções: um túnel só para `/mcp` (ex.: Cloudflare Tunnel) ou um servidor na nuvem. Esta pergunta **não bloqueia** as fases F0 a F5; a Spec 12 só precisa estar `Aprovada` na F6.

Decisões tomadas:
- **Q11.2 (reflete aqui):** pseudônimos (RN-13, RN-14).
- **Q12.1:** cada usuário autoriza o próprio acesso; o admin revoga todos.
- **Q12.2:** HTTP + `stdio` de desenvolvimento.
- **Q12.3:** o cliente é o Claude.ai → OAuth com Passport (RN-03).

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Cliente Claude.ai: OAuth com Passport; pseudônimos (RN-13, RN-14); Q12.1–Q12.3 decididas; Q12.4 aberta para a F6 | Respostas do usuário |
