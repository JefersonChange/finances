# ADR 1: Separar proposta (rascunho) de fato (lançamento aprovado)

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-12 |
| Specs | 00, 04, 08, 09, 12 |

## Contexto
Os dados entram no sistema por três caminhos que criam lançamento: formulário (a pessoa escolhe o tipo e pode anexar comprovantes), cliente MCP e recorrências automáticas. A extração do anexo **não** cria lançamento ([ADR 11](0011-documento-anexo-do-lancamento.md)); só sugere valor e data fiscais. Se rascunho virasse fato sozinho, um erro de digitação, de leitura da nota ou uma alucinação do modelo viraria um número "oficial" de custo de um funcionário.

## Decisão
Todo dado entra como **proposta** (`status = RASCUNHO`). Só uma **pessoa autenticada** transforma uma proposta em **fato** (`status = APROVADO`), e o sistema grava quem aprovou e quando (`aprovado_por`, `aprovado_em`).

- Relatórios e respostas MCP só leem lançamentos `APROVADO`.
- Nenhum Job, comando, seed ou tool MCP aprova nada (invariantes I1 e I2).
- A regra é garantida em três camadas: `CHECK` no banco (I1), Action `AprovarLancamento` (exige um `User`) e testes.

```mermaid
flowchart LR
    F[Formulário + tipo] --> R[RASCUNHO]
    M[Cliente MCP] --> R
    C[Recorrência] --> R
    R -->|anexa comprovante| D[Documento + extração]
    D -->|humano confere anexo| D
    R -->|humano aprova lançamento| A[APROVADO]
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
- O modelo de IA pode errar sem causar dano: no pior caso, sugere valor/data errados no anexo; o lançamento só entra no relatório depois que a pessoa aprova (Spec 04).
- Mudança aprovada pelo usuário (2026-12-12): em mês **aberto**, o admin pode desaprovar um lançamento (volta a `RASCUNHO`, com motivo e auditoria). Em mês fechado, só ajuste (ADR 7).
- Mudança aprovada pelo usuário (2026-12-13): documento é anexo; conferir o anexo não aprova o lançamento (ADR 11).
