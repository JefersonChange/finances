# Spec NN: <nome>

> Copie este arquivo para `NN-nome-da-area.md` e preencha todas as seções.
> Se uma seção não se aplica, escreva "Não se aplica" e diga por quê. Não apague a seção.

| Campo | Valor |
|---|---|
| Status | Rascunho · Em revisão · Aprovada · Implementada |
| Fase | F0..F7 |
| Depende de | Spec NN, Spec NN |
| ADRs relacionados | ADR N |

## 1. Objetivo
Uma ou duas frases: que problema esta parte resolve.

## 2. Escopo
- **Dentro:** ...
- **Fora:** ... (e em qual spec isso está, se estiver em alguma)

## 3. Atores e permissões
Quem usa (admin, revisor, consulta, cliente MCP) e o que cada um pode fazer.

## 4. Regras de negócio
- **RN-01:** ... (cada regra numerada, testável, sem ambiguidade)

## 5. Invariantes envolvidas
Quais de I1..I10 esta spec toca e como as garante.

## 6. Modelo de dados
Tabelas e colunas criadas ou alteradas, constraints e índices, com o porquê de cada um.

## 7. Contratos
- **API:** método, rota, request, response, códigos de erro (422, 403, 409...).
- **MCP:** tools afetadas, parâmetros e formato de saída.
- **Eventos/Jobs:** o que é disparado e em qual fila.

## 8. Interface (se houver tela)
Telas, componentes e **todos os estados**: vazio, carregando, erro, sucesso, sem permissão. Recursos do Vue usados e por quê.

## 9. Casos de borda e modos de falha
O que pode dar errado e o que o sistema faz em cada caso.

## 10. Critérios de aceite
Cenários no formato **Dado / Quando / Então**, um por regra de negócio importante.

## 11. Testes planejados
Lista dos testes (unitário, feature, Vitest, E2E) que provam os critérios de aceite.

## 12. Perguntas em aberto
O que ainda precisa de decisão do usuário. **Spec com pergunta em aberto não pode ser aprovada.**

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
