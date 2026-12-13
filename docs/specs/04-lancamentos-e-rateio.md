# Spec 04: Lançamentos e rateio

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F1 (API), F2 (telas) |
| Depende de | Spec 01, 02, 03 |
| ADRs relacionados | ADR 1 (proposta vs. fato), ADR 7 (fechamento e ajustes), ADR 11 (documento anexo) |

## 1. Objetivo
Registrar cada custo ou retorno (o **lançamento**) e dividi-lo entre um ou mais funcionários (o **rateio**), separando o que é proposta (`RASCUNHO`) do que é fato (`APROVADO`).

## 2. Escopo
- **Dentro:** criar, editar, aprovar, rejeitar e excluir lançamentos; rateio; lançamento de `AJUSTE`; idempotência; lista com filtros; `RateioEditor`; comando `invariantes:verificar` (as consultas de I1, I3, I4, I5).
- **Fora:** conferência do anexo (Spec 08), recorrência (Spec 09), MCP (Spec 12) — todos **chamam as mesmas Actions** desta spec. Fechamento de mês (Spec 10). Documento não cria lançamento ([ADR 11](../adr/0011-documento-anexo-do-lancamento.md)).

## 3. Atores e permissões
- `admin`, `revisor`: criar, editar rascunho, aprovar (inclusive o que criaram), rejeitar, excluir rascunho.
- `admin`: desaprovar lançamento de mês aberto (RN-17).
- `consulta`: leitura.
- Cliente MCP: só cria `RASCUNHO` (Spec 12).
- Sistema (Job/comando): só cria `RASCUNHO` (Spec 09). Extração (Spec 08) não cria lançamento.

## 4. Regras de negócio
**Campos e estados**
- **RN-01:** Campos: `tipo_id` (ativo, **obrigatório**; escolhido pela pessoa; custo ou retorno conforme a direção do tipo), `descricao` (1–255), `valor` (decimal > 0, no máximo 2 casas, até 999.999.999.999,99), `data_competencia` (data; o mês ao qual o valor pertence), `data_pagamento` (opcional), `observacao` (opcional, texto livre), `origem`, `idempotency_key` (opcional). Comprovantes ficam em `documentos.lancamento_id` (N anexos por lançamento), não em `lancamentos.documento_id`.
- **RN-02:** `origem` ∈ `FORM`, `MCP`, `AJUSTE`, definida pela Action que cria, nunca pelo cliente. **Não existe** `DOCUMENTO` nem `RECORRENTE`. Lançamento da tela, com ou sem arquivo, é `FORM`.
- **RN-03:** Estados: `RASCUNHO → APROVADO`, `RASCUNHO → REJEITADO` e `APROVADO → RASCUNHO` (desaprovar, só em mês aberto, RN-17). Não há outras transições. `REJEITADO` é final.
- **RN-04:** Só uma pessoa autenticada aprova. A Action `AprovarLancamento` exige um `User` com papel `admin` ou `revisor` e grava `aprovado_por` e `aprovado_em` (agora, `timestamptz`) na mesma transação que muda o status.
- **RN-05:** Rejeitar exige `motivo` (3–500 caracteres), gravado em `motivo_rejeicao`, e registra `rejeitado_por`/`rejeitado_em`.
- **RN-06:** Só `RASCUNHO` pode ser editado ou excluído. Para corrigir um aprovado: em mês **aberto**, o admin desaprova (RN-17) e o lançamento é editado como rascunho; em mês **fechado**, a correção é um `AJUSTE` (RN-14).

**Rateio**
- **RN-07:** Rateio = lista de `{funcionario_id, percentual}`; percentual com até 2 casas, `0 < p ≤ 100`; um funcionário aparece no máximo uma vez por lançamento.
- **RN-08:** [Invariante I3] Se um lançamento tem rateio, a soma dos percentuais é **exatamente 100,00** (comparação em centésimos inteiros, sem `float`).
- **RN-09:** [Invariante I4] Aprovar sem rateio é recusado (422).
- **RN-10:** Rascunho pode ser salvo sem rateio (ex.: vindo do MCP). Se tiver rateio, ele já precisa somar 100 (RN-08).
- **RN-11:** Valor atribuído a cada funcionário (usado em relatórios) = `valor × percentual / 100`, arredondado a centavos; a sobra de centavos do arredondamento vai para a linha de **maior percentual** (empate: menor `funcionario_id`), para que Σ partes = valor.

**Dinheiro**
- **RN-12:** [Invariante I5] `valor` é `NUMERIC(14,2)` no banco (positivo; negativo só em `AJUSTE`, RN-14), `Brick\Money\Money` (BRL) no PHP e string decimal (`"123.45"`) no JSON; o front converte para centavos inteiros.

**Idempotência**
- **RN-13:** Se `idempotency_key` vier e já existir, a Action devolve o lançamento existente (200, não 201) sem criar outro, **desde que** o conteúdo seja igual; com conteúdo diferente → 409.

**Ajuste**
- **RN-14:** `AJUSTE` corrige um lançamento aprovado de **mês fechado**: cria um lançamento novo com `origem = AJUSTE`, `ajusta_lancamento_id` apontando para o original, **mesmo tipo**, `data_competencia` = primeiro dia do **mês corrente** e o próprio rateio. O `valor` é a **diferença** (final − original): positivo aumenta, negativo reduz, nunca zero. Nasce `RASCUNHO` e passa pela aprovação humana. Original de mês aberto → 409 "use Desaprovar".
- **RN-15:** Data de competência em mês fechado → 409 na criação, edição e aprovação de qualquer lançamento não-AJUSTE (Spec 10, I7).

**Lista**
- **RN-17:** Desaprovar (`DesaprovarLancamento`): só `admin`, só se a competência estiver em mês **aberto**, exige `motivo` (3–500). Volta para `RASCUNHO`, limpa `aprovado_por`/`aprovado_em` e registra `desaprovado_por`, `desaprovado_em` e `motivo_desaprovacao` (o último ciclo; o histórico completo fica na auditoria). Os anexos permanecem; um documento `APROVADO` (conferido) não volta de status.
- **RN-18:** No cadastro o comprovante é o **primeiro** passo (`POST /documentos`; `lancamento_id` pode ser null). A extração sugere valor, data e descrição no formulário. O humano escolhe o tipo, ajusta e salva; aí os ids vão em `documento_ids` e a Action liga os anexos. Depois do rascunho existir, mais arquivos em `POST /lancamentos/{id}/documentos`. Conferir ou rejeitar anexo **não** cria, aprova nem apaga o lançamento (Spec 08). Extração **nunca** altera `tipo_id`.
- **RN-19:** No cadastro de custo ou retorno, `data_competencia` vem **sugerida com a data de hoje** (fuso `America/Sao_Paulo`). Se um comprovante anexado tiver data de emissão extraída, ela **substitui** a sugestão (RN-18, ADR 11). `data_pagamento` começa **vazia**. Tudo é só sugestão: a pessoa pode trocar a data antes de salvar. Na edição de um rascunho, a data gravada é mantida.
- **RN-16:** Filtros: funcionário, tipo, direção, status, origem, período de competência (`de`/`ate`), texto na descrição. Ordenação padrão: `data_competencia DESC, id DESC`.

## 5. Invariantes envolvidas
- **I1:** `CHECK (status <> 'APROVADO' OR (aprovado_por IS NOT NULL AND aprovado_em IS NOT NULL))` + RN-04 + teste.
- **I3:** RN-08 na Action + consulta no `invariantes:verificar` (`GROUP BY lancamento_id HAVING SUM(percentual) <> 100`). Não há constraint de banco para somas entre linhas; um trigger foi descartado por ser difícil de ensinar e testar (ver Q04.5).
- **I4:** RN-09 + consulta (`APROVADO` sem linhas em `rateios`).
- **I5:** RN-12 + consulta no catálogo do Postgres que falha se alguma coluna de dinheiro não for `numeric` + regra do PHPStan/ESLint proibindo `float` em classes de dinheiro (Spec 14).
- **I7:** RN-15 (detalhe na Spec 10).

## 6. Modelo de dados
`lancamentos`:
| Coluna | Tipo | Constraint e porquê |
|---|---|---|
| `id` | bigint PK | |
| `tipo_id` | FK `tipos_lancamento` `ON DELETE RESTRICT` | Tipo usado não pode sumir |
| ~~`documento_id`~~ | removido da v1 alvo | O anexo aponta para o lançamento (`documentos.lancamento_id`, Spec 05), não o contrário |
| `descricao` | varchar(255) | |
| `valor` | `NUMERIC(14,2)` `CHECK (valor > 0 OR (origem = 'AJUSTE' AND valor <> 0))` | I5; comentário: "só ajuste pode ser negativo, para reduzir um valor de mês fechado (RN-14)" |
| `data_competencia` | date | Base dos relatórios |
| `data_pagamento` | date NULL | |
| `origem` | varchar(12) `CHECK IN (...)` | |
| `status` | varchar(10) `CHECK IN ('RASCUNHO','APROVADO','REJEITADO')` | |
| `observacao` | text NULL | Para o RAG futuro (Spec 15) |
| `criado_por` | FK users NULL | NULL quando criado pelo sistema (recorrência) |
| `aprovado_por`, `aprovado_em` | FK users NULL, timestamptz NULL | `CHECK` da I1 |
| `desaprovado_por`, `desaprovado_em`, `motivo_desaprovacao` | NULL | RN-17 |
| `rejeitado_por`, `rejeitado_em`, `motivo_rejeicao` | NULL | `CHECK (status <> 'REJEITADO' OR motivo_rejeicao IS NOT NULL)` |
| `ajusta_lancamento_id` | FK lancamentos NULL | `CHECK ((origem = 'AJUSTE') = (ajusta_lancamento_id IS NOT NULL))`: todo ajuste aponta para o original e só ajuste aponta |
| `idempotency_key` | varchar(100) `UNIQUE` NULL | RN-13 |
| timestamps | timestamptz | |

Índices: `(data_competencia, status)`, `(tipo_id)`.

`rateios`: `lancamento_id` FK `ON DELETE CASCADE`, `funcionario_id` FK `RESTRICT`, `percentual NUMERIC(5,2) CHECK (percentual > 0 AND percentual <= 100)`, **PK (lancamento_id, funcionario_id)** — comentário: "um funcionário aparece uma vez por lançamento (RN-07)".

## 7. Contratos
- **API** (`/api/v1/lancamentos`):
  - `GET /` filtros da RN-16, paginado → `LancamentoResource` (com `tipo`, `rateios[]`, `valor` string).
  - `POST /` `{tipo_id, descricao, valor:"123.45", data_competencia, data_pagamento?, observacao?, rateios:[{funcionario_id, percentual:"50.00"}], idempotency_key?}` → 201 · 200 (idempotente) · 409 (chave com conteúdo diferente; mês fechado) · 422.
  - `PATCH /{id}` (só rascunho) → 200 · 409 · 422.
  - `POST /{id}/aprovar` → 200 · 409 (não é rascunho; mês fechado) · 422 (sem rateio / Σ≠100).
  - `POST /{id}/rejeitar` `{motivo}` → 200 · 409 · 422.
  - `POST /{id}/desaprovar` `{motivo}` (admin) → 200 · 403 · 409 (não aprovado; mês fechado) · 422.
  - `POST /{id}/ajustar` `{valor_final, descricao, rateios?}` → 201 (cria rascunho AJUSTE com a diferença) · 409 se o original não for aprovado, se for de mês aberto ou se a diferença for zero.
  - `DELETE /{id}` (só rascunho) → 204 · 409.
  - Aprovação em lote: `POST /api/v1/lancamentos/aprovar-lote {ids:[]}` → 200 `{aprovados:[], falhas:[{id, motivo}]}`.
- **MCP:** `consultar_lancamentos`, `criar_rascunho_lancamento` (Spec 12).
- **Actions:** `CriarRascunhoLancamento`, `AtualizarRascunhoLancamento`, `AprovarLancamento`, `RejeitarLancamento`, `DesaprovarLancamento`, `CriarAjusteLancamento`, `ExcluirRascunhoLancamento`, `ValidarRateio`.

## 8. Interface
- **Não há menu global "Lançamentos".** Na lista de funcionários, cada linha tem **Adicionar custo** e **Adicionar retorno**. As listas ficam em `/funcionarios/:id/custos` e `/funcionarios/:id/retornos` (`FuncionarioLancamentosView`, `KeepAlive`). Filtro fixo por `funcionario_id` + `direcao`.
- **Formulário** (`LancamentoFormView`): **primeiro** o dropdown "Tipo de custo" ou "Tipo de retorno" (só tipos da direção da rota). Sem tipo o anexo fica bloqueado. A competência já vem com a **data de hoje** (RN-19). Depois o comprovante; a extração preenche descrição, valor e a competência (data de emissão), e o arquivo aparece **ao lado**. Em seguida `RateioEditor`. Novo lançamento parte com rateio 100% no funcionário da tela. Sem tipo o save é 422.
- **`RateioEditor`** (`defineModel`): linhas funcionário + percentual; soma ao vivo (`computed`); aviso quando Σ ≠ 100 (`watch`); botão "Dividir igualmente" (resto de centésimos na primeira linha); mostra o valor em R$ de cada parte (mesma regra da RN-11).
- Estados: vazio, carregando, erro, 422 mapeado nos campos, 409 com mensagem ("Mês fechado: use Ajustar"), sem permissão.
- Botões: "Salvar rascunho" e "Salvar e aprovar" (este último = duas chamadas, criar + aprovar, feitas pelo humano).

## 9. Casos de borda e modos de falha
- Dois revisores aprovam o mesmo rascunho ao mesmo tempo → `SELECT ... FOR UPDATE` na Action; o segundo recebe 409.
- Percentuais 33,33 + 33,33 + 33,33 = 99,99 → 422; o "Dividir igualmente" gera 33,34 + 33,33 + 33,33.
- Funcionário desativado depois do rascunho criado → aprovação ainda é permitida (o rateio já existia).
- `valor` enviado como número JSON (`123.45`) em vez de string → 422 (evita `float` na desserialização).

## 10. Critérios de aceite
- **RN-04/I1:** Dado um rascunho com rateio válido, quando um revisor aprova, então status `APROVADO`, `aprovado_por` = revisor e `aprovado_em` preenchido; e um `UPDATE` SQL direto para `APROVADO` sem `aprovado_por` falha no banco.
- **RN-08/I3:** Dado rateio 60 + 30, quando se salva, então 422 "A soma do rateio deve ser 100%".
- **RN-09/I4:** Dado rascunho sem rateio, quando se aprova, então 422.
- **RN-06:** Dado um lançamento aprovado, quando se tenta `PATCH`, então 409.
- **RN-11:** Dado R$ 100,00 rateado 33,34/33,33/33,33, quando o relatório soma as partes, então dá exatamente R$ 100,00.
- **RN-12/I5:** Dado `valor: 0.1 + 0.2` enviado como número, então 422; dado `"0.30"`, então gravado `0.30`.
- **RN-13:** Dada a mesma `idempotency_key` 3 vezes com o mesmo conteúdo, então existe 1 lançamento.
- **RN-14:** Dado um aprovado de R$ 500 em mês fechado, quando se ajusta para R$ 450, então nasce um `RASCUNHO` com `origem = AJUSTE`, valor `-50.00`, competência no mês corrente e o original intacto; e um `INSERT` com valor negativo e `origem = FORM` falha no banco.
- **RN-19:** Dado um novo custo aberto em 13/12/2026, então a competência sugerida é 13/12/2026 e o pagamento está vazio; quando se anexa uma nota com emissão 05/12/2026, então a competência passa a 05/12/2026.
- **RN-17:** Dado um aprovado em mês aberto, quando o admin desaprova com motivo, então ele volta a `RASCUNHO` sem `aprovado_por`; quando um `revisor` tenta, então 403; em mês fechado, então 409.

## 11. Testes planejados
- Unitário: `ValidarRateio` (soma, duplicado, limites); distribuição de centavos (RN-11) com dataset.
- Feature: cada RN acima; Policies por papel; aprovação concorrente; constraint I1 via SQL direto.
- Comando: `invariantes:verificar` sai com 0 no banco limpo e ≠ 0 quando se insere à força um rateio que soma 90.
- Vitest: `RateioEditor` (soma, aviso, dividir igualmente), `MoneyInput`.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q04.1:** rascunho pode ficar sem rateio; aprovar exige (RN-09, RN-10).
- **Q04.2:** a sobra de centavos vai para a maior parte (RN-11).
- **Q04.3:** em mês aberto, o admin pode desaprovar (RN-17); o AJUSTE fica só para mês fechado.
- **Q04.4:** valor negativo permitido **só** em `origem = AJUSTE`. **Isso muda o PROMPT** (`valor > 0`); o ADR 7 registra a mudança.
- **Q04.5:** sem trigger para Σ = 100; garantido por Action + `invariantes:verificar` no CI.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q04.1–Q04.5 decididas: desaprovar em mês aberto (RN-17), ajuste com valor negativo pela diferença | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F1: API completa (RN-01 a RN-17, lote) com testes. Decisões: RN-11 calculada na view SQL `partes_rateio` (ADR 5); `periodos_fechados` criada já na F1 com o schema da Spec 10, para RN-14/15/17; `documento_id` e `recorrencia_id` sem FK até F3/F5; PATCH recebe o lançamento completo; `valor_final` do ajuste pode ser 0; Actions de apoio `GarantirCompetenciaAberta`, `ValidarMotivo`, `AprovarLancamentosEmLote` | Implementação da F1 (decisões aprovadas pelo usuário) |
| 2026-12-13 | Gastos e retornos por funcionário; tipo em dropdown separado por direção; menu global de Lançamentos removido | Pedido do usuário |
| 2026-12-13 | F2: LancamentosView (filtros na URL, ações por papel e status, modal de motivo), LancamentoFormView com RateioEditor e "Salvar e aprovar" (duas chamadas). "Ajustar" (mês fechado) ganha tela na F5 junto com o fechamento. Status → Implementada | Fim da F2 |
| 2026-12-13 | RN-18: comprovante escolhido no cadastro; POST no mesmo clique de salvar | Pedido do usuário |
| 2026-12-13 | RN-01/02/18: anexo no lançamento; sem `origem = DOCUMENTO`; tipo só no cadastro (ADR 11) | Pedido do usuário |
| 2026-12-13 | RN-19: competência sugerida com a data de hoje (antes: dia 1 do mês); emissão do comprovante substitui; pagamento vazio | Pedido do usuário |
