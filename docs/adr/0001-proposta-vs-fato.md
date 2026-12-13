# ADR 1: Separar proposta (rascunho) de fato (lançamento aprovado)

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-12 |
| Specs | 00, 04, 08, 09, 12 |

## Contexto
Os dados entram no sistema por quatro caminhos: formulário, documento lido por extração (que pode errar), cliente MCP (um modelo de IA externo) e recorrências automáticas. Três desses caminhos são feitos por máquinas. Se o que elas produzem fosse direto para os relatórios, um erro de leitura de uma nota ou uma alucinação do modelo viraria um número "oficial" de custo de um funcionário.

## Decisão
Todo dado entra como **proposta** (`status = RASCUNHO`). Só uma **pessoa autenticada** transforma uma proposta em **fato** (`status = APROVADO`), e o sistema grava quem aprovou e quando (`aprovado_por`, `aprovado_em`).

- Relatórios e respostas MCP só leem lançamentos `APROVADO`.
- Nenhum Job, comando, seed ou tool MCP aprova nada (invariantes I1 e I2).
- A regra é garantida em três camadas: `CHECK` no banco (I1), Action `AprovarLancamento` (exige um `User`) e testes.

```mermaid
flowchart LR
    F[Formulário] --> R[RASCUNHO]
    D[Documento + extração] --> R
    M[Cliente MCP] --> R
    C[Recorrência] --> R
    R -->|humano aprova| A[APROVADO]
    R -->|humano rejeita| X[REJEITADO]
    A -->|admin desaprova, só mês aberto| R
    A --> REL[Relatórios e respostas MCP]
```

## Alternativas consideradas
- **Aprovar automaticamente quando a confiança da extração for alta.** Descartada: a confiança é calculada por regras e pode estar errada justamente nos casos que ninguém previu. Um único número errado num relatório entregue custa mais do que um clique de revisão.
- **Uma tabela para rascunhos e outra para lançamentos.** Descartada: duplicaria colunas, Actions e telas. Um campo `status` com transições controladas resolve com menos código.

## Consequências
- Sempre existe trabalho humano de revisão, mesmo para salários recorrentes. A aprovação em lote (Spec 09) reduz esse custo.
- "Quem aprovou?" sempre tem resposta, o que facilita auditar.
- O modelo de IA pode errar sem causar dano: no pior caso, gera um rascunho ruim que alguém rejeita.
- Mudança aprovada pelo usuário (2026-12-12): em mês **aberto**, o admin pode desaprovar um lançamento (volta a `RASCUNHO`, com motivo e auditoria). Em mês fechado, só ajuste (ADR 7).
