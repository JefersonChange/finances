# Spec 15: Preparação para o RAG (removida)

| Campo | Valor |
|---|---|
| Status | Removida |
| Fase | — |
| Depende de | — |
| ADRs relacionados | [ADR 6](../adr/0006-sem-rag.md) (sem RAG no projeto) |

## 1. Objetivo

Esta spec **não faz parte do produto**. O projeto não tem RAG nem preparação para ele: não há
embeddings, tabelas vetoriais, busca semântica, roteiro de degraus nem gatilho para começar. O
banco usa a imagem oficial `postgres:19-bookworm`, sem a extensão `vector` (Spec 14 RN-01).

Os dados que esta spec conferia continuam no sistema, cada um pelo seu próprio motivo
(ADR 6, seção Decisão):

- `documentos.texto_extraido`: Spec 06 RN-08;
- `lancamentos.observacao`: Spec 04;
- `periodos_fechados.snapshot`: Spec 10 RN-13 e [Invariante I7];
- `mcp_lacunas`: Spec 12 RN-09 (inclusive a contagem dos últimos 30 dias na tela).

O arquivo fica para guardar o histórico da decisão.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q15.1 decidida (gatilho de ≥ 10 lacunas qualitativas em 30 dias) | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-16 | Status → Removida; imagem `pgvector/pgvector` trocada por `postgres:19-bookworm`; Q15.1 sem efeito | Decisão do usuário: o projeto não precisa de RAG (ADR 6) |
