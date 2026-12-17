# app/Actions

**O que pertence aqui:** uma operação de negócio por classe (`final`, método público `executar`). É o único lugar com regra de negócio. Controllers, Jobs, comandos e tools MCP chamam estas classes.

**O que não pertence aqui:** `Request`/`Response` HTTP, formatação de JSON (isso é Resource), validação de formato de entrada (isso é FormRequest), consultas de relatório (isso é `app/Reports`).

| Pasta | Actions | Spec |
|---|---|---|
| `Auth/` | `AutenticarUsuario`, `EncerrarSessao` | 01 |
| `Usuarios/` | `CriarUsuario`, `AtualizarUsuario` (último admin, desativar, redefinir senha) | 01 |
| `Auditoria/` | `RegistrarAuditoria` (chamada pelas outras, dentro da mesma transação) | 01 |
| `Itens/` | `CriarItem`, `AtualizarItem`, `ExcluirItem` | 02 |
| `Grupos/` | `CriarGrupo`, `AtualizarGrupo`, `ExcluirGrupo` (sem itens) | 16 |
| `TiposLancamento/` | `CriarTipoLancamento`, `AtualizarTipoLancamento`, `ExcluirTipoLancamento` | 03 |
| `Documentos/` | `EnviarDocumento`, `NormalizarArquivoDocumento`, `ExtrairDadosDocumento`, `ReprocessarDocumento`, `ReabrirDocumento`, `DocumentoStateMachine` (único lugar que muda `documentos.status`; `executar()` = transição humana, `peloSistema()` = Jobs) | 05, 06 |
| `Revisao/` | `IniciarRevisao`, `RenovarRevisao`, `LiberarRevisao`, `SalvarRevisao`, `AprovarDocumento` (confere o anexo; não cria lançamento), `CopiarCamposParaLancamento`, `RejeitarDocumento` | 08 |
| `Lancamentos/` | `CriarRascunhoLancamento`, `AtualizarRascunhoLancamento`, `AprovarLancamento`, `RejeitarLancamento`, `DesaprovarLancamento`, `CriarAjusteLancamento`, `ExcluirRascunhoLancamento`, `AprovarLancamentosEmLote`, `ValidarMotivo`, `GarantirCompetenciaAberta` | 04 |
| `Mcp/` | `CriarRascunhoViaMcp` (porta de rascunhos com `origem = MCP` + auditoria `mcp.rascunho_criado`), `RegistrarLacunaMcp` (grava a pergunta já mascarada), `GerarTokenMcp` (grava só o hash no `.env`) | 11, 12 |

**Exemplo:** o `LancamentoController::aprovar` só autoriza (Policy) e chama `AprovarLancamento::executar($lancamento, $usuario)`. A Action confere o papel, trava a linha, verifica status e mês, grava `aprovado_por` e registra a auditoria. Se algo não pode acontecer, ela lança `ConflitoException` (409) ou `ValidationException` (422).

**Regras desta pasta:**
- Toda Action nova tem teste (CLAUDE.md). O teste de arquitetura em `tests/Arch` exige `final` + `executar`.
- Só `AprovarLancamento` escreve `status = APROVADO` ([Invariante I1], [ADR 1](../../../docs/adr/0001-proposta-vs-fato.md)).
- Nenhum `float` aqui (`tests/Arch/SemFloatEmDinheiroTest.php`, [Invariante I5]).
