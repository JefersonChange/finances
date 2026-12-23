# Resumo da pasta `docs`

1. `docs/` guarda a documentação escrita do projeto; a especificação mestre continua no `PROMPT.md`, na raiz.
2. `specs/` tem uma spec por assunto (00 a 16), cada uma seguindo o `_TEMPLATE.md`.
3. `specs/SPECS.md` é o índice: status de cada spec (Rascunho → Em revisão → Aprovada → Implementada), fase e dependências.
4. As specs 09 (Recorrências) e 15 (Preparação para o RAG) aparecem como `Removida` no índice.
5. `adr/` reúne as decisões técnicas (ADRs 1 a 14), no formato Contexto → Decisão → Alternativas → Consequências.
6. Exemplos de ADR: proposta separada de fato (1), modelo local em CPU via Ollama (2), números vindos de SQL (5) e controle por item (12).
7. O ADR 7 (fechamento e ajustes) é citado nas specs e no índice, mas ainda não existe arquivo `0007` na pasta `adr/`.
8. `backend/ARQUITETURA.md` explica o Laravel: Controllers, Jobs, comandos e tools MCP chamam as mesmas Actions.
9. `frontend/ARQUITETURA.md` traz a regra de dependência do Vue 3, e `frontend/trainee.md` ensina a criar um módulo usando o de itens como molde.
10. `glossario.md` define os termos do domínio (Item, Item da nota, Lançamento...) usados no código, nas specs e nas telas.
