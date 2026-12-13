# Spec 15: Preparação para o RAG futuro (sem implementar RAG)

| Campo | Valor |
|---|---|
| Status | Aprovada |
| Fase | F7 (conferência); os dados são preenchidos desde F1/F3/F5/F6 |
| Depende de | Spec 04, 05, 10, 12, 14 |
| ADRs relacionados | ADR 6 (RAG adiado) |

## 1. Objetivo
Deixar guardado tudo o que um RAG futuro precisaria, sem construí-lo agora, e definir **quando** vale a pena construí-lo.

## 2. Escopo
- **Dentro:** conferência de que os dados existem e são preenchidos; ADR 6 com os degraus e o gatilho; relatório simples das lacunas.
- **Fora:** embeddings, tabelas vetoriais, `CREATE EXTENSION vector`, busca semântica, qualquer chamada de modelo para isso.

## 3. Atores e permissões
`admin` vê as lacunas (Spec 12).

## 4. Regras de negócio
- **RN-01:** A imagem do Postgres tem a extensão `vector` **disponível** (`SELECT * FROM pg_available_extensions WHERE name = 'vector'` retorna uma linha), mas ela **não** é criada e não há colunas vetoriais.
- **RN-02:** `documentos.texto_extraido` é preenchido por toda estratégia que obtém texto (XML: texto dos campos; PDF: camada de texto; modelo: transcrição).
- **RN-03:** `lancamentos.observacao` existe e é editável em todos os formulários (opcional).
- **RN-04:** `periodos_fechados.snapshot` guarda o conteúdo completo (Spec 10 RN-13).
- **RN-05:** `mcp_lacunas` registra perguntas não respondidas (Spec 12 RN-09).
- **RN-06:** ADR 6 descreve os degraus: (1) busca textual do Postgres com `tsvector` em configuração `portuguese`; (2) pgvector + embeddings locais; (3) busca híbrida. E o **gatilho**: lacunas **qualitativas** recorrentes em `mcp_lacunas` (perguntas sobre conteúdo de documentos ou observações, não sobre números), com gatilho inicial de ≥ 10 lacunas desse tipo em 30 dias (revisável).
- **RN-07:** A tela de lacunas (Spec 12) mostra a contagem dos últimos 30 dias para acompanhar o gatilho.

## 5. Invariantes envolvidas
- **I8:** mesmo com RAG no futuro, números continuam vindo de SQL (ADR 6 reforça).
- **I9:** `texto_extraido` nunca sai pelo MCP na v1.

## 6. Modelo de dados
Nada novo (colunas já previstas nas Specs 04, 05, 10, 12).

## 7. Contratos
Nenhum novo.

## 8. Interface
Contador de lacunas (Spec 12).

## 9. Casos de borda e modos de falha
- Documento aprovado sem texto (manuscrito sem extração) → `texto_extraido` NULL; aceitável.

## 10. Critérios de aceite
- **RN-01:** Dado o banco de dev, então `vector` está em `pg_available_extensions` e **não** em `pg_extension`.
- **RN-02:** Dado um XML extraído, então `texto_extraido` não é nulo.
- **RN-06:** O ADR 6 existe com os 3 degraus e o gatilho.

## 11. Testes planejados
- Feature: extensão disponível e não criada; `texto_extraido` preenchido por estratégia.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q15.1:** gatilho inicial de ≥ 10 lacunas qualitativas em 30 dias.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q15.1 decidida | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
