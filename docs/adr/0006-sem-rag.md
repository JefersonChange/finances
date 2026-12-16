# ADR 6: Sem RAG no projeto (e sem preparação dedicada para ele)

| Campo | Valor |
|---|---|
| Status | Aceito (decisão do usuário em 2026-12-16) |
| Data | 2026-12-16 |
| Specs | 14, 15 (Removida) |

## Contexto

**RAG** (*Retrieval-Augmented Generation*, "geração aumentada por busca") é a técnica de buscar
trechos de texto relevantes (por exemplo, o texto dos comprovantes) e entregá-los a um modelo de
linguagem para ele responder perguntas sobre esse conteúdo. Normalmente usa **embeddings**
(vetores que representam o sentido do texto) guardados numa tabela vetorial, como a extensão
`vector` do Postgres (pgvector).

O PROMPT original não pedia o RAG na v1, mas pedia uma **preparação** para ele (Spec 15):

- a imagem `pgvector/pgvector` no lugar do Postgres puro, para a extensão `vector` ficar
  *disponível* sem ser usada;
- um ADR 6 descrevendo três degraus futuros (busca textual com `tsvector`, depois pgvector com
  embeddings locais, depois busca híbrida) e um **gatilho** para começar (≥ 10 lacunas
  qualitativas em 30 dias);
- uma conferência, na F7, de que os dados que o RAG usaria estão sendo guardados.

O usuário decidiu que o projeto **não precisa de RAG**, nem agora nem como plano previsto.

## Decisão

1. **O RAG sai do projeto.** Não há embeddings, tabelas vetoriais, busca semântica nem roteiro
   de degraus. A Spec 15 fica com status `Removida` (só o registro, como a Spec 09).
2. **O banco usa a imagem oficial `postgres:19-bookworm`** no `docker-compose.yml` e no CI, no
   lugar de `pgvector/pgvector:0.8.7-pg19`. A extensão `vector` deixa de estar disponível.
   - [Decisão] `19-bookworm`, e não só `19`: a imagem do pgvector era construída sobre o Debian 12
     (bookworm). Mantendo a mesma versão do Postgres **e** a mesma base, o volume
     `postgres-data` que já existe continua sendo lido sem `pg_upgrade`, e a ordenação de texto
     (que depende da `glibc` do sistema) não muda, então os índices não precisam de `REINDEX`.
   - A extensão `unaccent`, que o projeto usa, faz parte do Postgres (pacote *contrib*) e
     continua na imagem oficial.
3. **Os dados que a Spec 15 conferia continuam, porque servem a outras coisas:**

   | Dado | Para que serve sem RAG |
   |---|---|
   | `documentos.texto_extraido` | Guarda o texto que a extração leu (Spec 06 RN-08): ajuda a conferir uma extração e a investigar erros. |
   | `lancamentos.observacao` | Nota livre da pessoa sobre o lançamento (Spec 04). |
   | `periodos_fechados.snapshot` | Prova do mês fechado, com hash reprodutível ([Invariante I7], Spec 10). |
   | `mcp_lacunas` | Mostra que perguntas as tools do MCP não respondem, para decidir que tool criar (Spec 12 RN-09). |

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| **Manter a Spec 15 como estava** (preparação + ADR com degraus e gatilho) | O usuário não quer o RAG nem como plano. Manter o roteiro e a imagem especial seria custo de manutenção sem uso. |
| **Tirar só a documentação e manter a imagem `pgvector/pgvector`** | A extensão ficaria instalada sem motivo, e a imagem de terceiros atrasa em relação à oficial a cada versão nova do Postgres. |
| **Trocar para `postgres:19`** (sem fixar a base) | Hoje essa tag aponta para outra versão do Debian. Com outra `glibc`, a ordenação de texto pode mudar e os índices de texto do volume existente ficariam inconsistentes até um `REINDEX`. |
| **Remover também `mcp_lacunas`** (tabela, tool, painel) | As lacunas são úteis sem RAG: mostram o que falta no MCP. Remover mudaria a Spec 12, já implementada, sem ganho. |

## Consequências

- A F7 fica sem o item "ADR 6 (RAG)" e sem a Spec 15. O PROMPT.md, o `SPECS.md`, o README e
  os comentários do código deixam de prometer um RAG futuro.
- A regra do CLAUDE.md e do AGENTS.md que coloca "RAG/embeddings/tabelas vetoriais" fora do
  escopo continua valendo, agora sem prazo.
- Dois comentários em migrations já commitadas ainda citam o RAG e a Spec 15
  (`2026_12_13_100400_create_lancamentos_table.php` e
  `2026_12_18_100000_create_mcp_lacunas_table.php`). Eles **não** foram editados, porque o
  projeto proíbe mudar migration commitada; leia-os como histórico. O papel atual de cada
  coluna está na tabela da Decisão acima.
- Quem já tem o volume do banco não precisa fazer nada além de `docker compose pull postgres`
  e `docker compose up -d postgres`.
- Se um dia for preciso perguntar sobre o *conteúdo* dos comprovantes, isso volta como uma spec
  nova e um ADR novo, que substitui este. O primeiro passo mais barato seria a busca textual do
  próprio Postgres (`tsvector`), que não precisa de extensão.
