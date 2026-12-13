# app/Reports

**O que pertence aqui:** consultas SQL de leitura que produzem números para tela, CSV e MCP ([ADR 5](../../../docs/adr/0005-numeros-via-sql.md)). Uma classe por relatório, com o SQL comentado.

**Relatórios:** `Roi` (a fórmula do ROI com `NULLIF`, [Invariante I10]), `LinhaDoTempoItem`, `ResumoPorItemMes`, `EvolucaoItem`, `RankingRoi`, `TotaisPorTipo`, `IndicadoresDashboard` e `SnapshotPeriodo` (Spec 10). Todos partem de `ConsultaBase::lancamentosAprovados()`: cada lançamento conta inteiro para o item dele ([ADR 12](../../../docs/adr/0012-controle-financeiro-por-item.md)).

**O que não pertence aqui:** escrita no banco, regra de negócio de alteração (isso é `app/Actions`).

**Regra:** valores saem como string decimal (`"1234.56"`), nunca float.
