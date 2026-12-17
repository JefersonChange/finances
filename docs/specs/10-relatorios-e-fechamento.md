# Spec 10: Relatórios, dashboard e fechamento de mês

| Campo | Valor |
|---|---|
| Status | Aprovada |
| Fase | F5; FI (por item) |
| Depende de | Spec 02, 03, 04 |
| ADRs relacionados | ADR 5 (números via SQL), ADR 7 (fechamento e ajustes), [ADR 12](../adr/0012-controle-financeiro-por-item.md) (item), [ADR 14](../adr/0014-graficos-apache-echarts.md) (gráficos) |

## 1. Objetivo
Responder "quanto cada item custa e quanto traz de retorno" (ex.: quanto o cartão de crédito custou no mês; se o curso já se pagou) com números vindos **só de SQL**, e congelar meses fechados para que um relatório entregue não mude depois.

## 2. Escopo
- **Dentro:** consultas em `app/Reports/`, Dashboard, tela de Relatórios, exportação CSV, `FecharPeriodo`, snapshot com hash, selo "Fechado", bloqueio de alterações (I7).
- **Fora:** texto narrativo gerado por IA (fora da v1); ajuste em si (Spec 04 RN-14); respostas MCP (Spec 12, reusa as mesmas consultas).

## 3. Atores e permissões
- Todos os papéis: ver relatórios e dashboard, exportar CSV.
- `admin`: fechar mês.

## 4. Regras de negócio
**Base de cálculo**
- **RN-01:** Só lançamentos `APROVADO` entram em relatórios. Rascunhos aparecem só como contadores de pendência.
- **RN-02:** Período por **data de competência** (padrão, sempre escrito no cabeçalho do relatório: "Por competência"). Opção "Por data de pagamento" disponível; lançamentos sem `data_pagamento` ficam de fora nessa visão e o relatório diz quantos ficaram de fora.
- **RN-03:** O valor de um lançamento conta **inteiro** para o item dele (Spec 04 RN-07). Antes da fase FI, contava a parte do rateio.
- **RN-04:** Investimento = Σ valores de tipos `CUSTO`; Retorno = Σ valores de tipos `RETORNO`; Saldo = Retorno − Investimento.
- **RN-05:** [Invariante I10] ROI = (Retorno − Investimento) / Investimento, calculado em SQL com `NULLIF(investimento, 0)`; investimento 0 → `null` (tela mostra "—" com dica "sem investimento no período"). Precisão: `NUMERIC` com 4 casas; exibido como percentual com 1 casa.
- **RN-06:** Ajustes (`origem = AJUSTE`) entram no mês da **sua** competência (mês corrente quando criados), não no mês original.

**Consultas (`app/Reports/`)** — cada uma é uma classe com o SQL comentado:
- **RN-07:** `ResumoPorItemMes` (investimento, retorno, saldo, ROI por item por mês).
- **RN-08:** `EvolucaoItem` (série mensal de um item, meses sem movimento aparecem com zero, via `generate_series`).
- **RN-09:** `RankingRoi` (itens ordenados por ROI desc, `null` por último; empate por saldo).
- **RN-10:** `TotaisPorTipo` (Σ por tipo e direção no período).
- **RN-11:** `IndicadoresDashboard` (cards do mês, contador de documentos `AGUARDANDO_REVISAO` + `FALHA`, rascunhos pendentes, taxa de correção humana — Spec 08 RN-14).

**Fechamento**
- **RN-12:** `FecharPeriodo(competencia, user)`: exige papel `admin`; mês já fechado → 409; mês futuro ou corrente → 422 (Q10.3). Pré-condição: não pode haver rascunhos com competência no mês nem documentos em `RECEBIDO`, `NORMALIZANDO`, `EXTRAINDO`, `AGUARDANDO_REVISAO` ou `FALHA` cuja data de emissão caia no mês (quando conhecida). Se houver → 409 com a lista de pendências. A ordem do fechamento é livre.
- **RN-13:** O snapshot é o resultado completo de RN-07, RN-09 e RN-10 do mês, mais a lista de lançamentos aprovados (id, item, tipo, valor), serializado em **JSON canônico** (chaves em ordem alfabética, valores monetários como string, sem espaços). `snapshot_hash = SHA-256` desse JSON.
- **RN-14:** Reprodutibilidade: recalcular o snapshot de um mês fechado a partir do banco produz o **mesmo hash**. O `invariantes:verificar` confere isso para todos os meses fechados.
- **RN-15:** [Invariante I7] Com o mês fechado, a Action de criar, editar, aprovar, rejeitar ou excluir qualquer lançamento cuja `data_competencia` esteja nele → 409. Além da Action, um **trigger** `BEFORE INSERT OR UPDATE OR DELETE` em `lancamentos` recusa a mudança (Q10.4).
- **RN-16:** Mês fechado não é reaberto (sem rota nem comando). Em mês **aberto**, um lançamento aprovado pode ser desaprovado pelo admin (Spec 04 RN-17); em mês fechado, só por AJUSTE.

**CSV**
- **RN-17:** Exportação CSV de cada relatório: UTF-8 com BOM, separador `;`, decimal com vírgula, datas `dd/mm/aaaa` (abre certo no Excel pt-BR). Os números vêm das mesmas consultas. Sem CPF nem CNPJ.

## 5. Invariantes envolvidas
- **I7:** RN-15 (Action + trigger + teste) e RN-14.
- **I8:** as tools MCP chamam estas mesmas classes.
- **I10:** RN-05 + teste.
- **I5:** somas em `NUMERIC`; o PHP recebe strings e usa `brick/money`.

## 6. Modelo de dados
`periodos_fechados`: `competencia DATE PK CHECK (extract(day from competencia) = 1)` (comentário: "o mês é representado pelo dia 1; evita dois registros para o mesmo mês"), `fechado_por` FK users NOT NULL, `fechado_em timestamptz NOT NULL`, `snapshot jsonb NOT NULL`, `snapshot_hash char(64) NOT NULL`.
Trigger `bloquear_mes_fechado()` (RN-15) com comentário `[Invariante I7]`.
Índice em `lancamentos (status, data_competencia)` já previsto na Spec 04.

## 7. Contratos
- **API:**
  - `GET /api/v1/relatorios/resumo?de=AAAA-MM&ate=AAAA-MM&item_id=&base=competencia|pagamento`
  - `GET /api/v1/relatorios/evolucao/{item}?de=&ate=`
  - `GET /api/v1/relatorios/ranking?de=&ate=`
  - `GET /api/v1/relatorios/totais-por-tipo?de=&ate=&direcao=`
  - `GET /api/v1/dashboard?mes=AAAA-MM`
  - Qualquer um com `?formato=csv` → `text/csv`.
  - `GET /api/v1/periodos-fechados`; `POST /api/v1/periodos-fechados {competencia:"AAAA-MM"}` → 201 · 403 · 409 · 422.
- Números no JSON: strings decimais (`"1234.56"`, ROI `"0.2500"` ou `null`).

## 8. Interface
- **Dashboard**: 4 cards (Investimento, Retorno, Saldo, ROI do mês) com seletor de mês; gráfico de evolução (Apache ECharts, `echarts`, assíncrono com `Suspense`); ranking de ROI (top 10); card "Documentos aguardando revisão" (link para a fila); taxa de correção humana.
- **Relatórios**: filtros (período, item, base de data); tabelas por item e por tipo; botão "Exportar CSV"; meses fechados com selo **Fechado** (e o hash curto, com tooltip explicando); botão **Fechar mês** (só admin) com modal de confirmação que mostra as pendências do mês.
- Estados: vazio ("Nenhum lançamento aprovado no período"), carregando, erro, ROI nulo ("—"), sem permissão (botão Fechar mês oculto; 403 se chamado).
- Gráficos com tabela alternativa acessível (botão "ver como tabela").

## 9. Casos de borda e modos de falha
- Lançamento aprovado de item desativado → aparece normalmente.
- Item só com custos (cartão de crédito) → ROI −100% enquanto nada voltar; item só com retornos → ROI `null` ("—").
- Mês sem nenhum lançamento → pode ser fechado (snapshot vazio, hash do JSON vazio canônico).
- Mudança de fuso/horário de verão → competência é `DATE`, não sofre efeito.

## 10. Critérios de aceite
- **RN-05/I10:** Dado item com retorno R$ 500 e investimento R$ 0, então ROI `null` sem erro; com investimento R$ 1.000 e retorno R$ 1.250, ROI `0.2500`.
- **RN-03:** Dado um lançamento de R$ 1.000 do item A, então A tem investimento R$ 1.000 e o item B não ganha nada dele.
- **RN-14:** Dado um mês fechado, quando o snapshot é recalculado, então o hash é igual ao gravado.
- **RN-12:** Dado um rascunho com competência em março, quando o admin fecha março, então 409 com o rascunho listado; dado o mês corrente, então 422.
- **RN-15/I7:** Dado um mês fechado, quando se tenta aprovar/editar um lançamento dele (pela API ou por `UPDATE` SQL direto), então 409 / erro do banco; e o ajuste nasce no mês corrente.
- **RN-17:** Dado o CSV exportado, então usa `;`, vírgula decimal e os totais batem com a tela.

## 11. Testes planejados
- Unitário/Feature: cada classe de `app/Reports/` com dataset fixo e resultado esperado em centavos; ROI zero; valor inteiro por item; base de pagamento.
- Feature: fechar mês (permissão, 409, 422, hash reprodutível), trigger I7 via SQL direto, CSV.
- Vitest: cards com ROI nulo; formatação `Intl`.
- E2E: aprovado aparece no relatório do item (final do fluxo da Spec 08).

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q10.1:** não fecha com pendências (RN-12).
- **Q10.2:** mês fechado nunca reabre (RN-16).
- **Q10.3:** ordem livre; o mês corrente e os futuros não fecham.
- **Q10.4:** trigger no banco para a I7 (RN-15).

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q10.1–Q10.4 decididas; relação com desaprovar | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F1: tabela `periodos_fechados` criada com o schema da seção 6 (usada para consultar se um mês está fechado). Fechar mês, snapshot, hash e trigger da I7 continuam na F5. `App\Reports\Roi::expressao()` (RN-05/I10) já existe e é testada | Antecipação aprovada pelo usuário na F1 |
| 2026-12-13 | **Por item** (ADR 12): consultas por item (`ResumoPorItemMes`, `EvolucaoItem`), valor inteiro (sem rateio), trigger só em `lancamentos`, snapshot com item. Status → Em revisão | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Status → Aprovada (mudança de escopo, ADR 12) | Aprovação explícita do usuário |
| 2026-12-13 | Fase FI: relatórios por item (`ResumoPorItemMes`, `EvolucaoItem`, `RankingRoi`, `LinhaDoTempoItem`), CSV com coluna "Item", snapshot com `item_id`. Critério de aceite da RN-03 reescrito sem rateio | Implementação da FI |
| 2026-12-17 | Gráfico de evolução passa a usar Apache ECharts (`echarts`), assíncrono com `Suspense` (ADR 14) | Pedido do usuário |
