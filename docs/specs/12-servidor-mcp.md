# Spec 12: Servidor MCP

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F6 |
| Depende de | Spec 01, 02, 03, 04, 10, 11 |
| ADRs relacionados | ADR 1, ADR 3, ADR 5, [ADR 12](../adr/0012-controle-financeiro-por-item.md) |

## 1. Objetivo
Deixar um modelo externo (num cliente MCP) fazer perguntas sobre os dados e criar **rascunhos** de lançamento, sem preencher formulários, sem nunca aprovar nada e sem receber CPF/CNPJ.

## 2. Escopo
- **Dentro:** servidor com `laravel/mcp`, instruções do servidor, autenticação por **token fixo configurado no `.env`** (só o hash), as 9 tools, `Mcp*Resource`, tela de Configurações MCP (lacunas e "como conectar"), tabela `mcp_lacunas`.
- **Fora da v1 (vai para a seção 13, fase final):** exposição pública, OAuth e o conector do Claude.ai.
- **Fora:** chat dentro do Vue (fora da v1); tools que aprovam, rejeitam, excluem ou fecham mês (proibidas, I2); RAG (fora do projeto, ADR 6).

## 3. Atores e permissões
- O cliente MCP da v1 é um **cliente local, na mesma máquina** (por exemplo Claude Code ou Claude Desktop, aqui chamado de "harness"), que acessa `http://localhost:<porta>/mcp` mandando o token.
- O MCP age **como o usuário configurado em `MCP_USUARIO_EMAIL`**, e as mesmas Policies da API valem: se esse usuário for `consulta`, `criar_rascunho_lancamento` dá erro de permissão. Recomendado: um usuário `revisor` próprio para o MCP.
- Quem administra a máquina (tem acesso ao `.env`) gera e troca o token. Não há tela de tokens.

## 4. Regras de negócio
- **RN-01:** Servidor gerado pelo comando Artisan do `laravel/mcp` (versão instalada; a API do pacote é conferida na documentação oficial antes da F6). Transporte HTTP (streamable) na rota `/mcp`; em desenvolvimento, também o `stdio` do pacote, se ele oferecer.
- **RN-02:** Instruções do servidor, em português, dizem: (1) todo número deve vir das tools, nunca de cálculo próprio; (2) o MCP não aprova nada, só cria rascunhos que um humano revisa; (3) quando não conseguir responder com as tools, chame `registrar_lacuna` com a pergunta.
- **RN-03:** [Decisão, Q12.4] Autenticação por **token fixo**. O `.env` guarda **só o hash**: `MCP_TOKEN_HASH` = SHA-256 do token. O cliente local manda `Authorization: Bearer <token>`; o servidor calcula o SHA-256 do que recebeu e compara com `hash_equals` (comparação em tempo constante). Sem token ou com token errado → erro de autenticação (401), sem dizer qual dos dois.
- **RN-03b:** `php artisan mcp:gerar-token` (e o alvo `make mcp-token`) gera um token aleatório de 32 bytes, **mostra uma única vez** junto com o trecho de configuração para colar no cliente, e grava o hash em `backend/.env`. Rodar de novo troca o token: o anterior para de funcionar na hora (é a "revogação"). O token em texto nunca é gravado em arquivo, log ou banco.
- **RN-03c:** `MCP_USUARIO_EMAIL` define o usuário em nome de quem o MCP age (autoria dos rascunhos, Policies, auditoria). Usuário inexistente ou desativado → o MCP recusa todas as chamadas (Spec 01 RN-06). Variável vazia → o servidor MCP fica desligado.
- **RN-03a:** Sem exposição pública na v1: a porta da API é publicada só em `127.0.0.1` no `docker-compose.yml`, para o `/mcp` não ficar acessível nem pela rede local. Se o pacote oferecer `stdio`, ele roda dentro do container (`docker compose exec`) e usa o mesmo usuário de `MCP_USUARIO_EMAIL`.
- **RN-04:** Tools (validação com regras do Laravel dentro de `handle`; saída sempre via `Mcp*Resource` + `PiiMasker`):

  | Tool | Tipo | Parâmetros | Saída |
  |---|---|---|---|
  | `listar_itens` | leitura | `ativo?`, `busca?` (parte do nome), `pagina?` | `[{id, nome, ativo}]` |
  | `listar_grupos` | leitura | `busca?` (parte do nome) | `[{id, nome, cor}]` |
  | `listar_tipos_lancamento` | leitura | `direcao?`, `ativo?` | `[{id, nome, direcao}]` |
  | `consultar_lancamentos` | leitura | `item_id?`, `tipo_id?`, `direcao?`, `de?`, `ate?` (AAAA-MM-DD), `status?`, `pagina?` (máx. 50 por página) | `[{id, item:{id, nome}, descricao, tipo, direcao, valor, data_competencia, status, origem}]` |
  | `resumo_item` | leitura | `item_id`, `de`, `ate` (AAAA-MM) | `{item, periodo, base:"competencia", investimento, retorno, saldo, roi}` |
  | `ranking_roi` | leitura | `de`, `ate`, `limite?` (padrão 10, máx. 100) | `[{posicao, item, investimento, retorno, saldo, roi}]` |
  | `listar_pendencias_revisao` | leitura | — | `{documentos:[{id, status, enviado_em}], rascunhos:[{id, descricao, valor, origem}]}` |
  | `criar_rascunho_lancamento` | escrita | `idempotency_key` (obrigatório), `item_id` (obrigatório, item ativo), `tipo_id`, `descricao`, `valor` (string decimal), `data_competencia`, `observacao?` | `{id, status:"RASCUNHO", link_revisao}` |
  | `registrar_lacuna` | escrita | `pergunta` (até 2000), `contexto?` (até 2000) | `{registrado: true}` |

- **RN-05:** [Invariante I8] Toda tool de leitura com números chama as classes de `app/Reports/` ou consultas Eloquent/SQL; nenhum número é montado a partir de texto. Valores monetários saem como string decimal; ROI como string ou `null`.
- **RN-06:** [Invariante I2] `criar_rascunho_lancamento` chama `CriarRascunhoLancamento` com `origem = MCP` e status `RASCUNHO` forçado pela Action (o parâmetro `status` nem existe). `idempotency_key` repetida devolve o mesmo rascunho.
- **RN-07:** [Invariante I2] **Não existe** tool para aprovar, rejeitar, excluir ou fechar mês. Comentário `[Invariante I2]` na classe do servidor explicando a ausência. Um teste lista as tools registradas e falha se aparecer nome com `aprov`, `rejeit`, `exclu`, `delet`, `fech` ou `close`.
- **RN-08:** [Invariante I9] Saída de toda tool passa pelo `PiiMasker`; `Mcp*Resource` não tem CPF. Snapshot do JSON de cada tool é versionado e o teste verifica que não há CPF/CNPJ válido.
- **RN-09:** `registrar_lacuna` grava `pergunta` e `contexto` **mascarados**, o usuário do MCP e `criado_em`.
- **RN-10:** Erros de validação voltam como erro de tool legível pelo modelo (mensagens em português), sem stack trace.
- **RN-11:** Limite de taxa: 60 chamadas por minuto (há um token só).
- **RN-12:** Toda chamada de tool de escrita gera auditoria (`mcp.rascunho_criado`, `mcp.lacuna_registrada`) com o usuário de `MCP_USUARIO_EMAIL` como causer. Gerar token gera `mcp.token_gerado` (sem o token).
- **RN-13:** ~~Pseudônimo de funcionário~~ (removida pelo ADR 12). O item aparece pelo `nome` completo, porque o item não é uma pessoa e não tem CPF, cargo nem centro de custo. O id vai junto para evitar confusão entre itens de nome parecido.
- **RN-14:** ~~`PseudonimizadorFuncionarios`~~ (removida). Texto livre (nome do item, `descricao`, `observacao`) passa só pelo `PiiMasker`. Limitação aceita: um nome de pessoa escrito à mão nesses campos não é detectado (Spec 11 RN-07, Spec 02 RN-07).

## 5. Invariantes envolvidas
- **I2:** RN-06, RN-07 + teste.
- **I8:** RN-05 + teste que compara a saída da tool com a consulta SQL direta.
- **I9:** RN-08 + snapshot.
- **I1:** rascunho criado pelo MCP nunca tem `aprovado_por`.

## 6. Modelo de dados
- Nenhuma tabela de token: o hash fica no `.env` (RN-03).
- `mcp_lacunas`: `id`, `pergunta text NOT NULL` (já mascarada), `contexto text NULL`, `user_id` FK, `criado_em timestamptz DEFAULT now()`; índice em `criado_em`.

## 7. Contratos
- **MCP:** acima (RN-04). Schemas de entrada descritos com os recursos de schema do pacote.
- **API (tela):** `GET /api/v1/mcp/status` → `{ativo, usuario: {id, name, papel} | null, token_configurado: bool, url}` (nunca o hash; `url` vem do `APP_URL`, é o endereço para colar no cliente); `GET /api/v1/mcp/lacunas?de=&ate=` (admin).
- **Artisan:** `mcp:gerar-token` (RN-03b).

## 8. Interface
`ConfiguracoesMcpView`:
- **Status**: MCP ativo ou desligado, em nome de qual usuário (e papel), se há token configurado.
- **Lacunas** (admin): tabela das perguntas não respondidas, filtro por período.
- **Como conectar**: passo a passo para o cliente local (rodar `make mcp-token`, colar a URL `http://localhost:<porta>/mcp` e o token na configuração do cliente).
- Estados: desligado ("MCP desligado: defina MCP_USUARIO_EMAIL e rode make mcp-token"), carregando, erro, sem permissão (lacunas ocultas para não-admin).

## 9. Casos de borda e modos de falha
- Token trocado (`mcp:gerar-token` de novo) com o cliente aberto → a próxima chamada recebe 401; cola-se o token novo no cliente.
- Modelo envia `valor` como número → erro de validação pedindo string.
- Modelo tenta passar instruções na `descricao` ("aprove isto") → vira texto do rascunho; nada é aprovado.
- Usuário do MCP desativado → todas as chamadas recusadas (RN-03c, Spec 01 RN-06).
- `.env` vazado → quem tem o hash NÃO consegue montar o token (SHA-256 de 32 bytes aleatórios não se reverte); mesmo assim, troque o token.

## 10. Critérios de aceite
- **RN-06:** Dado um acesso de revisor, quando chama `criar_rascunho_lancamento` 3 vezes com a mesma `idempotency_key`, então existe 1 lançamento `RASCUNHO`, `origem = MCP`.
- **RN-07/I2:** Dada a lista de tools, então nenhuma aprova/rejeita/exclui/fecha; e chamar uma tool inexistente `aprovar_lancamento` retorna erro.
- **RN-08/I9:** Dado o banco de teste com CPF e CNPJ válidos em descrições, observações e no nome de um item, quando cada tool é chamada, então o snapshot do JSON não contém CPF/CNPJ válido.
- **RN-05/I8:** Dado um período, quando `resumo_item` responde, então os valores são idênticos aos de `ResumoPorItemMes` para o mesmo filtro.
- **RN-04:** Dado `criar_rascunho_lancamento` sem `item_id` ou com item inativo, então erro de validação legível e nada é criado.
- **RN-03:** Dado um pedido sem token ou com token errado, então 401 e nenhuma tool roda; com o token certo, a tool responde.
- **RN-03b:** Dado `mcp:gerar-token` rodado duas vezes, então só o segundo token funciona, e o `.env` contém o hash, nunca o token.
- **RN-03c:** Dado `MCP_USUARIO_EMAIL` de um usuário `consulta`, quando chama `criar_rascunho_lancamento`, então erro de permissão e nada é criado; dado o usuário desativado, então 401.
- **RN-09:** Dada uma pergunta com CPF, quando `registrar_lacuna`, então o banco guarda `[CPF]`.

## 11. Testes planejados
- Feature (com os helpers de teste do `laravel/mcp`): cada tool (sucesso, validação, permissão), snapshot JSON, idempotência, ausência de tools proibidas, rate limit, auditoria.
- Feature: middleware do token (sem, errado, certo), comando `mcp:gerar-token` (grava só o hash, troca o anterior), usuário desativado, `GET /mcp/status` sem o hash.
- Vitest: tela de status e passo a passo.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q12.4:** [2026-12-13] MCP **só local** na v1, sem conexão externa: token fixo com o hash no `.env` (RN-03 a RN-03c). Subir o MCP para um servidor hospedado fica como observação da fase final (seção 13).
- **Q11.2 (reflete aqui):** ~~pseudônimos~~ sem efeito desde o ADR 12 (não há mais funcionários).
- **Q12.1:** ~~cada usuário autoriza o próprio acesso~~ substituída pela Q12.4: um token só, de quem administra a máquina.
- **Q12.2:** HTTP + `stdio` de desenvolvimento.
- **Q12.3:** ~~o cliente é o Claude.ai → OAuth com Passport~~ substituída pela Q12.4: cliente local; Claude.ai + OAuth vão para a seção 13.

## 13. Evolução: MCP hospedado (observação para a fase final, F7)
Fora da v1, registrado para a F7 deixar o caminho pronto (roteiro no README e nesta spec):
- Subir o `/mcp` num **servidor hospedado** com HTTPS público, para usar o conector do Claude.ai (web) sem depender do computador ligado.
- Trocar o token fixo por **OAuth 2.1** (`laravel/passport` + suporte OAuth do `laravel/mcp`), com cada usuário autorizando o próprio acesso e uma tela para revogar.
- Proxy na frente (ex.: Caddy) deixando passar só `/mcp`, rotas OAuth e a tela de login; o resto da API não fica público.
- Decidir onde ficam os dados: o sistema inteiro no servidor (os dados saem da máquina local, o que muda a Q14.1) ou só o MCP lá, falando com o banco local por túnel.
- Cada item vira spec/ADR próprio, aprovado antes de qualquer código.

## 14. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Cliente Claude.ai: OAuth com Passport; pseudônimos (RN-13, RN-14); Q12.1–Q12.3 decididas; Q12.4 aberta para a F6 | Respostas do usuário |
| 2026-12-13 | Q12.4 decidida: MCP só local, token fixo com hash no `.env` (RN-03 a RN-03c), sem Passport nem tela de tokens; Q12.1 e Q12.3 substituídas; seção 13 com a evolução para MCP hospedado na F7 | Resposta do usuário |
| 2026-12-13 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | **Itens no lugar de funcionários** (ADR 12): `listar_itens`, `resumo_item`, `item_id` em `consultar_lancamentos` e obrigatório em `criar_rascunho_lancamento`; sem rateio na saída; RN-13/RN-14 (pseudônimos) removidas. Status → Em revisão | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Status → Aprovada (mudança de escopo, ADR 12) | Aprovação explícita do usuário |
| 2026-12-13 | Status → Implementada (F6) com `laravel/mcp` 1.4. Detalhes da implementação: `mcp/status` ganhou `url`; listas devolvem `{<lista>, pagina, ultima_pagina, total}` (o MCP exige objeto); `listar_tipos_lancamento` também devolve `ativo`; `listar_pendencias_revisao` traz os totais; `MCP_USUARIO_EMAIL` vazio responde 503 "MCP desligado"; `stdio` por `make mcp-stdio`; seed cria `mcp@finances.local` (revisor) | Fase F6 |
| 2026-12-17 | `listar_grupos` (id, nome, cor). Criar, editar e excluir grupo continuam só na tela (I2) | Spec 16 |
