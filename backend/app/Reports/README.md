# app/Reports

**O que pertence aqui:** consultas SQL de leitura que produzem números para tela, CSV e MCP ([ADR 5](../../../docs/adr/0005-numeros-via-sql.md)). Uma classe por relatório, com o SQL comentado.

**F1:** `Roi` (a fórmula do ROI com `NULLIF`, [Invariante I10]) e `LinhaDoTempoFuncionario`. Os relatórios mensais chegam na F5 (Spec 10) e reaproveitam `Roi::expressao()` e a view `partes_rateio`.

**O que não pertence aqui:** escrita no banco, regra de negócio de alteração (isso é `app/Actions`).

**Regra:** valores saem como string decimal (`"1234.56"`), nunca float.
