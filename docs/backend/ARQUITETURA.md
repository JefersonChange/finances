# Arquitetura do backend (Laravel)

> Para iniciantes: leia junto com o código. Cada arquivo tem um cabeçalho (O QUE É / POR QUE EXISTE / QUEM USA / CONCEITOS / VEJA TAMBÉM). Para um roteiro de estudo, pesquise os marcadores: `grep -rn "\[Laravel\]" backend/app`.

## Regra central: a regra de negócio mora num lugar só

Controllers (HTTP), Jobs (fila), comandos Artisan e tools MCP **chamam as mesmas Actions**. Nenhum deles decide regra de negócio.

```mermaid
flowchart LR
    subgraph Entradas
        HTTP[Controller<br/>+ FormRequest]
        JOB[Job na fila]
        CMD[Comando Artisan]
        MCP[Tool MCP]
    end
    subgraph Regra de negócio
        ACT[app/Actions<br/>uma operação por classe]
    end
    subgraph Dados
        MOD[app/Models<br/>Eloquent]
        DB[(PostgreSQL<br/>CHECK, UNIQUE, triggers)]
        REP[app/Reports<br/>SQL dos relatórios]
    end
    HTTP --> ACT
    JOB --> ACT
    CMD --> ACT
    MCP --> ACT
    ACT --> MOD --> DB
    HTTP -. leitura .-> REP --> DB
    MCP -. leitura .-> REP
    HTTP --> RES[Resource<br/>formato do JSON]
```

Exemplo real (F0): `POST /api/v1/login` → `AuthController::login` (fino) → `LoginRequest` (validação) → `AutenticarUsuario` (Action: limite de tentativas, usuário ativo) → `UsuarioResource` (JSON).

Exemplo real (F1), aprovar um lançamento:

```mermaid
sequenceDiagram
    participant SPA
    participant C as LancamentoController
    participant P as LancamentoPolicy
    participant A as AprovarLancamento
    participant DB as PostgreSQL
    SPA->>C: POST /api/v1/lancamentos/42/aprovar
    C->>P: aprovar? (papel admin/revisor)
    P-->>C: sim (senão 403)
    C->>A: executar(lancamento, usuário)
    A->>DB: SELECT ... FOR UPDATE (trava a linha)
    A->>A: é RASCUNHO? mês aberto?
    A->>DB: UPDATE status=APROVADO, aprovado_por, aprovado_em
    Note over DB: CHECK da I1 confere de novo
    A->>DB: INSERT auditoria (mesma transação)
    A-->>C: lançamento
    C-->>SPA: 200 LancamentoResource
```

Se o estado não permite (já aprovado, mês fechado), a Action lança `ConflitoException` → **409**. Se o dado está errado (item inativo, campo faltando), lança `ValidationException` → **422**.

## Pastas de `app/`

| Pasta | O que pertence | O que NÃO pertence |
|---|---|---|
| `Actions/` | Uma operação de negócio por classe, método `executar()`. Ex.: `AprovarLancamento`, `CriarItem` ([README](../../backend/app/Actions/README.md)) | Código HTTP (Request, Response) |
| `Data/` | Objetos de entrada tipados das Actions: `DadosLancamento`, `DadosItem`... | Lógica |
| `Enums/` | Valores fixos do domínio: `PapelUsuario`, `StatusLancamento`, `OrigemLancamento`, `DirecaoLancamento`, `StatusDocumento`, `FormatoDocumento`, `FonteCampo` | Lógica |
| `Models/` | Relações, casts e scopes (filtros) do Eloquent | Regra de negócio, validação |
| `Casts/` | Conversões coluna ↔ PHP. Ex.: `DinheiroCast` (NUMERIC ↔ `Brick\Money\Money`) | |
| `Policies/` | Quem pode o quê, por papel ([README](../../backend/app/Policies/README.md)) | Regras de estado (essas são 409 na Action) |
| `Exceptions/` | `ConflitoException` (409: o estado não permite), `TransicaoInvalidaException`, `VersaoDesatualizadaException` (409 com `version_atual`), `DocumentoDuplicadoException` (409 com `documento_id`) | |
| `Support/` | Funções puras: `Cpf`, `Dinheiro`, `Decimal`, `Csv`, `ValidacoesFiscais` (DV de chave e CNPJ alfanumérico) | Acesso a banco |
| `Http/Controllers/Api/V1/` | Recebe, chama Action, devolve Resource | `DB::`, regra de negócio (há teste de arquitetura que barra) |
| `Http/Requests/` | Validação de entrada (FormRequest), espelhada pelos schemas Zod do front | Regra de negócio |
| `Http/Resources/` | Formato do JSON de saída, campo a campo | Consultas |
| `Http/Middleware/` | Filtros de requisição. Ex.: `GarantirUsuarioAtivo`, `AutenticarClienteMcp` (token do `/mcp`) | |
| `Console/Commands/` | Comandos Artisan. Ex.: `usuarios:criar-admin`, `mcp:gerar-token` | Regra de negócio (chamam Actions) |
| `Reports/` | Consultas SQL de leitura: `Roi`, `LinhaDoTempoItem`; relatórios mensais por item (F5, FI) | Escrita |
| `Extracao/` | Cascata de extração ([ADR 4](../adr/0004-extracao-em-cascata.md)): `OrquestradorExtracao`, `CalculadoraConfianca`, `Extratores/` (`NfeXmlExtractor`, `PdfTextLayerExtractor`; `LocalVisionExtractor` na F4) ([README](../../backend/app/Extracao/README.md)) | Mudar status do documento, decidir ação a partir do texto extraído |
| `Jobs/` | `NormalizarDocumento` (fila `default`), `ExtrairDocumento` (fila `extracao`): só chamam Actions | Regra de negócio |
| `Privacidade/` | `PiiMasker` (interface) e `SensitiveDataMasker` (CPF/CNPJ com DV válido → `[CPF]`/`[CNPJ]`, [ADR 3](../adr/0003-masker-php-vs-presidio.md)) | Detectar nomes de pessoas (fora da v1) |
| `Logging/` | `MascararPiiProcessor` e o tap `AplicarMascaraPii`: todo canal de log passa pelo masker | |
| `Mcp/` | `Servers/FinancesServer` (instruções + lista de tools), `Tools/` (8 tools, base `FerramentaMcp`: usuário, erros legíveis e masker na saída), `Resources/` (`Mcp*Resource`: só os campos que o modelo precisa), `UsuarioMcp` (em nome de quem o MCP age) | Regra de negócio (chamam Actions e `Reports/`); tool de aprovar, rejeitar, excluir ou fechar mês (I2) |

## Onde cada invariante é garantida
Tabela oficial na [Spec 00](../specs/00-visao-geral.md#5-invariantes-envolvidas). Cada garantia no código tem o marcador `[Invariante In]`. O que já existe na F1:

| # | Banco | Action | Teste | `invariantes:verificar` |
|---|---|---|---|---|
| I1 | `CHECK lancamentos_aprovado_tem_aprovador` | `AprovarLancamento` (exige `User` admin/revisor) | `TransicoesDeStatusTest`, `ConstraintsDoBancoTest` | ✅ |
| I3 | `lancamentos.item_id NOT NULL` + FK `lancamentos_item_id_foreign` (`RESTRICT`) | `CriarRascunhoLancamento` (item existe e ativo), `AtualizarRascunhoLancamento` (item não muda) | `LancamentoApiTest`, `ConstraintsDoBancoTest`, `FuncionariosViramItensTest` | ✅ |
| I4 | Retirada com o rateio ([ADR 12](../adr/0012-controle-financeiro-por-item.md)); o número fica reservado | — | — | — |
| I5 | `NUMERIC(14,2)`, `CHECK lancamentos_valor_positivo_ou_ajuste` | `Dinheiro`, `DinheiroCast`, FormRequest (string) | `SemFloatEmDinheiroTest`, `DinheiroTest` | ✅ (catálogo) |
| I7 | `periodos_fechados` (trigger na F5) | `GarantirCompetenciaAberta`, `CriarAjusteLancamento` | `TransicoesDeStatusTest` | F5 |
| I10 | — | `Roi::expressao()` (`NULLIF`) | `RoiTest` | (teste) |
| I1 (documentos) | — | `DocumentoStateMachine` (Jobs só pela porta `peloSistema`, que nunca chega a APROVADO/REJEITADO); `AprovarDocumento` aprova com o usuário da requisição | `DocumentoStateMachineTest`, `RevisaoDocumentoTest`, `StatusDocumentoSoPelaMaquinaTest` | — |
| I6 | `UNIQUE documentos.sha256`, índice único parcial `documentos_chave_acesso_unica` | `EnviarDocumento` (SHA-256 antes de gravar), `ExtrairDadosDocumento` (chave) | `EnvioDocumentoTest` | — |
| I2 | — | `FinancesServer` só registra leitura + rascunho + lacuna; `CriarRascunhoViaMcp` usa a porta única de rascunhos | `SnapshotMcpTest` (nomes proibidos), `ToolsMcpTest` (status ignorado), `AutenticacaoMcpTest` (`aprovar_lancamento` não existe) | (teste) |
| I8 | — | Tools de números chamam `Reports/` (`RankingRoi`) | `ToolsMcpTest` (`resumo_item` = soma de `ResumoPorItemMes`) | (teste) |
| I9 | `mcp_lacunas` recebe texto já mascarado | `FerramentaMcp` (masker no JSON final), `Mcp*Resource` (minimização), `RegistrarLacunaMcp` | `SnapshotMcpTest` (snapshot sem CPF/CNPJ), `SensitiveDataMaskerTest`, `LogEAuditoriaMascaradosTest` | (teste) |

## Dinheiro
- Coluna `NUMERIC(14,2)` → `DinheiroCast` → `Brick\Money\Money` → JSON `"123.45"`. Nunca `float`.
- Cada lançamento conta **inteiro** para o item dele ([ADR 12](../adr/0012-controle-financeiro-por-item.md)). Antes da fase FI havia rateio entre funcionários (percentuais e a view `partes_rateio`); a migration `2026_12_17_100000_funcionarios_viram_itens` converteu os dados e removeu as tabelas.

## Filas
| Fila | Conexão | Workers | Timeout | Uso |
|---|---|---|---|---|
| `default` | `redis` | 1 a 3 | 60 s | Tarefas rápidas (normalização de documentos, F3) |
| `extracao` | `redis-extracao` | **1** | 300 s | `ExtrairDocumento` (cascata; modelo local em CPU na F4). `retry_after` 330 s, maior que o timeout (`FilaDeExtracaoTest`) |

Configuração em `config/horizon.php` e `config/queue.php`, com o porquê em comentários `[Decisão]`.

## Qualidade
- `./vendor/bin/pint --test`: estilo (preset Laravel + `declare(strict_types=1)` obrigatório).
- `./vendor/bin/phpstan analyse`: Larastan no nível **max**. `tests/` fica fora porque o PHPStan não entende o `$this` das closures do Pest (comentário em `phpstan.neon`).
- `php artisan test`: Pest, no Postgres de verdade (banco `finances_testing`).
- `tests/Arch/`: regras de arquitetura como teste (strict types, Controllers sem `DB::`, Actions finais com `executar`).
