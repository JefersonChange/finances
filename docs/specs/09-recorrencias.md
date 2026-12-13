# Spec 09: Recorrências (salário e outros valores mensais)

| Campo | Valor |
|---|---|
| Status | Aprovada |
| Fase | F5 |
| Depende de | Spec 02, 03, 04, 10 (meses fechados) |
| ADRs relacionados | ADR 1 |

## 1. Objetivo
Evitar digitar todo mês os mesmos valores (salário, vale, plano de saúde): o sistema gera **rascunhos** automaticamente, e um humano os aprova em lote.

## 2. Escopo
- **Dentro:** CRUD de recorrências, comando agendado `recorrencias:gerar`, idempotência, tela de aprovação em lote.
- **Fora:** reajuste automático, cálculo de encargos, rateio entre vários funcionários numa recorrência (cada recorrência é de um funcionário, 100%).

## 3. Atores e permissões
- `admin`: CRUD (Q01.1).
- `admin`, `revisor`: aprovação em lote.
- Sistema: o comando cria **apenas** `RASCUNHO`.

## 4. Regras de negócio
- **RN-01:** Campos: `funcionario_id` (ativo), `tipo_id` (ativo), `descricao` (padrão: nome do tipo), `valor` (> 0, `NUMERIC(14,2)`), `dia_do_mes` (1–31), `inicio` (data), `fim` (data NULL, ≥ `inicio`), `ativo`.
- **RN-02:** Para cada recorrência ativa e cada mês `M` em que ela vale (`inicio ≤ data ≤ fim`), a **data de geração** é o `dia_do_mes` de `M`; se o mês não tiver esse dia (ex.: 31 em fevereiro), usa o último dia do mês.
- **RN-03:** `recorrencias:gerar` roda diariamente às 06:00 (`America/Sao_Paulo`). Gera o rascunho de `M` quando `hoje ≥ data de geração` e ainda não existe. Recupera meses perdidos (servidor desligado) **desde que o mês não esteja fechado**; meses fechados são pulados com aviso no log.
- **RN-04:** Rascunho gerado: `origem = RECORRENTE`, `recorrencia_id`, `data_competencia` = data de geração, valor da recorrência **no momento da geração**, rateio 100% para o funcionário, `criado_por = NULL` (sistema).
- **RN-05:** Idempotência por `(recorrencia_id, mês da competência)`: `UNIQUE` parcial em `lancamentos (recorrencia_id, date_trunc('month', data_competencia))`. Rodar o comando 2 vezes no mesmo dia não duplica. Um rascunho **rejeitado** também conta (não é recriado).
- **RN-06:** Editar valor ou dia de uma recorrência afeta só gerações futuras; rascunhos já gerados não mudam.
- **RN-07:** Funcionário desativado ou desligado: a recorrência para de gerar (Spec 02 RN-09).
- **RN-10:** Primeira geração: se `inicio ≤ data de geração` do mês de `inicio`, esse mês já gera; senão, começa no mês seguinte.
- **RN-08:** Aprovação em lote: a tela lista rascunhos `RECORRENTE` (filtro por competência), permite marcar vários e aprovar; cada um passa por `AprovarLancamento` individualmente; o resultado mostra quais aprovaram e quais falharam (com motivo).
- **RN-09:** Antes de aprovar em lote, o revisor pode editar o valor de um rascunho (ex.: salário com hora extra).

## 5. Invariantes envolvidas
- **I1:** o comando nunca aprova; o lote chama `AprovarLancamento` com o usuário logado.
- **I3/I4:** rateio 100% para um funcionário.
- **I7:** RN-03 (não gera em mês fechado).

## 6. Modelo de dados
`lancamentos_recorrentes`: `id`, `funcionario_id` FK, `tipo_id` FK, `descricao`, `valor NUMERIC(14,2) CHECK (valor > 0)`, `dia_do_mes smallint CHECK (dia_do_mes BETWEEN 1 AND 31)`, `inicio date`, `fim date NULL CHECK (fim IS NULL OR fim >= inicio)`, `ativo`, `criado_por`, timestamps.
`lancamentos.recorrencia_id` FK NULL + índice único parcial da RN-05 (comentário: "uma geração por recorrência por mês; protege contra o agendador rodar duas vezes").

## 7. Contratos
- **API:** `GET|POST /api/v1/recorrencias`, `PATCH|DELETE /api/v1/recorrencias/{id}` (DELETE só sem lançamentos gerados; senão desativar → 409). Aprovação em lote usa `POST /api/v1/lancamentos/aprovar-lote` (Spec 04).
- **Comando:** `recorrencias:gerar {--data=AAAA-MM-DD}` (a opção simula "hoje", para testes e para recuperar) → imprime quantos gerou e quantos pulou.
- **Agendamento:** `Schedule::command('recorrencias:gerar')->dailyAt('06:00')->withoutOverlapping()`.

## 8. Interface
- `RecorrenciasView`: aba **Cadastro** (tabela + modal) e aba **Aprovar** (rascunhos gerados, checkbox por linha e "marcar todos", `MoneyInput` editável na linha, botão "Aprovar selecionados" com confirmação).
- Estados: vazio ("Nenhuma recorrência" / "Nenhum rascunho para aprovar neste mês"), carregando, erro, resultado parcial do lote (lista de falhas), sem permissão.

## 9. Casos de borda e modos de falha
- Recorrência criada no dia 20 com `dia_do_mes = 5` e `inicio` no dia 1 do mês atual → gera o rascunho do mês atual na próxima execução (RN-10, com a recuperação da RN-03).
- Fuso: comando roda à meia-noite UTC por engano → sempre usar `now('America/Sao_Paulo')`.

## 10. Critérios de aceite
- **RN-02:** Dada recorrência dia 31, quando gerada para fevereiro, então competência = último dia de fevereiro.
- **RN-05:** Dado o comando rodado 2 vezes no mesmo dia, então 1 rascunho por recorrência.
- **RN-03:** Dado o mês anterior fechado e sem rascunho, quando o comando roda, então não gera para ele.
- **RN-08:** Dados 3 rascunhos, um com mês fechado, quando aprovados em lote, então 2 aprovados e 1 falha com motivo.

## 11. Testes planejados
- Feature: comando com `--data` (dia 31, idempotência, recuperação, mês fechado, funcionário inativo, fim da recorrência); CRUD; aprovação em lote.
- Vitest: seleção em lote e resultado parcial.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q09.1:** primeira geração pela RN-10.
- **Q09.2:** o comando roda às 06:00.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q09.1 e Q09.2 decididas (RN-10); CRUD só admin | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
