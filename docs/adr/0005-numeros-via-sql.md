# ADR 5: Números vêm de SQL, nunca do modelo

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-12 |
| Specs | 00, 10, 12 |

## Contexto
O sistema responde perguntas como "quanto a Ana custou em março?" na tela e pelo MCP, onde um modelo de linguagem externo conversa com o usuário. Modelos de linguagem são ótimos com texto e ruins com aritmética: somam errado, arredondam do jeito errado e às vezes inventam números com toda a confiança.

## Decisão
Todo número mostrado em tela, exportado em CSV ou devolvido por uma tool MCP sai de uma **consulta SQL** sobre lançamentos aprovados (invariante I8).

- As consultas ficam em `backend/app/Reports/`, uma classe por relatório, com o SQL comentado.
- As tools MCP chamam essas mesmas classes. O modelo do cliente recebe os números prontos e só os explica.
- As instruções do servidor MCP dizem ao modelo que números vêm das tools e que ele não deve calcular por conta própria.
- Dinheiro é `NUMERIC(14,2)` no banco e string no JSON, nunca `float` (I5). ROI com investimento zero é `null` (I10).

## Alternativas consideradas
- **Mandar os lançamentos para o modelo somar.** Descartada: o resultado não é reproduzível nem auditável, e a mesma pergunta poderia dar respostas diferentes.
- **Calcular em PHP percorrendo coleções.** Descartada como regra geral: o Postgres soma `NUMERIC` sem erro de arredondamento, é mais rápido e o SQL é a "fonte da verdade" única que tela, CSV e MCP compartilham.

## Consequências
- Um teste compara a saída de cada tool MCP com a consulta SQL direta (I8).
- Uma pergunta que as tools não cobrem não é respondida "no chute": o modelo chama `registrar_lacuna`, e as lacunas mostram o que falta construir (Spec 12 RN-09).
- Quem lê o código encontra todas as fórmulas de negócio em `app/Reports/`, num lugar só.
