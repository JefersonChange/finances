# Resumo da pasta backend

A pasta `backend/` é uma API REST em Laravel 13 e PHP 8.5, servida em `/api/v1` (`routes/api.php`) e executada em container com `docker compose`.
A regra de negócio fica só em `app/Actions/`, organizada por assunto: Lancamentos, Itens, Grupos, Periodos, Documentos, Revisao, Usuarios, Auth, Auditoria e TiposLancamento.
Os controllers em `app/Http/Controllers` são finos: validam a entrada com FormRequests (`app/Http/Requests`) e respondem com Resources (`app/Http/Resources`).
O fluxo do lançamento tem Actions próprias para criar rascunho, aprovar, aprovar em lote, desaprovar, rejeitar e criar `AJUSTE`, e só um humano aprova.
O fechamento de mês (`FecharPeriodo`) e a `GarantirCompetenciaAberta` impedem que um mês fechado mude; a correção entra como lançamento `AJUSTE`.
A extração de documentos (`app/Extracao`) é uma cascata configurada em `config/finances.php`: XML de NF-e, depois texto do PDF e, por último, o modelo local via Ollama.
Essa extração roda no Job `ExtrairDocumento`, na fila `extracao`, e a `CalculadoraConfianca` calcula a confiança por regras determinísticas.
O servidor MCP (`app/Mcp`) expõe tools de consulta e de rascunho, como `ConsultarLancamentos`, `ResumoItem`, `RankingRoi` e `CriarRascunhoLancamento`, sem aprovar nem fechar mês.
Os números de relatórios e dashboard vêm de consultas SQL em `app/Reports` (ROI, totais por tipo, evolução do item), e o `PiiMasker` em `app/Privacidade` mascara dados pessoais.
Os testes usam Pest em `tests/` (Arch, Feature e Unit), e o comando `php artisan invariantes:verificar` confere as invariantes no banco.
