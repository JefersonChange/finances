# Arquitetura do backend (Laravel)

> **Aviso (2026-12-13):** o produto passou a ser um controle financeiro **por item**, sem rateio ([ADR 12](../adr/0012-controle-financeiro-por-item.md)). Este guia descreve o código **atual**, que ainda usa funcionários e rateio até a fase **FI** (PROMPT seção 14). A FI atualiza este arquivo junto com o código.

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
    A->>A: é RASCUNHO? mês aberto? rateio soma 100?
    A->>DB: UPDATE status=APROVADO, aprovado_por, aprovado_em
    Note over DB: CHECK da I1 confere de novo
    A->>DB: INSERT auditoria (mesma transação)
    A-->>C: lançamento
    C-->>SPA: 200 LancamentoResource
```

Se o estado não permite (já aprovado, mês fechado), a Action lança `ConflitoException` → **409**. Se o dado está errado (sem rateio, soma 90), lança `ValidationException` → **422**.

## Pastas de `app/`

| Pasta | O que pertence | O que NÃO pertence |
|---|---|---|
| `Actions/` | Uma operação de negócio por classe, método `executar()`. Ex.: `AprovarLancamento`, `CriarFuncionario` ([README](../../backend/app/Actions/README.md)) | Código HTTP (Request, Response) |
| `Data/` | Objetos de entrada tipados das Actions: `DadosLancamento`, `LinhaRateio`... | Lógica |
| `Enums/` | Valores fixos do domínio: `PapelUsuario`, `StatusLancamento`, `OrigemLancamento`, `DirecaoLancamento`, `StatusDocumento`, `FormatoDocumento`, `FonteCampo` | Lógica |
| `Models/` | Relações, casts e scopes (filtros) do Eloquent | Regra de negócio, validação |
| `Casts/` | Conversões coluna ↔ PHP. Ex.: `DinheiroCast` (NUMERIC ↔ `Brick\Money\Money`) | |
| `Policies/` | Quem pode o quê, por papel ([README](../../backend/app/Policies/README.md)) | Regras de estado (essas são 409 na Action) |
| `Exceptions/` | `ConflitoException` (409: o estado não permite), `TransicaoInvalidaException`, `VersaoDesatualizadaException` (409 com `version_atual`), `DocumentoDuplicadoException` (409 com `documento_id`) | |
| `Support/` | Funções puras: `Cpf`, `Dinheiro`, `Percentual`, `Decimal`, `ValidacoesFiscais` (DV de chave e CNPJ alfanumérico) | Acesso a banco |
| `Rules/` | Regras de validação reutilizáveis. Ex.: `CpfValido` | |
| `Http/Controllers/Api/V1/` | Recebe, chama Action, devolve Resource | `DB::`, regra de negócio (há teste de arquitetura que barra) |
| `Http/Requests/` | Validação de entrada (FormRequest), espelhada pelos schemas Zod do front | Regra de negócio |
| `Http/Resources/` | Formato do JSON de saída, campo a campo | Consultas |
| `Http/Middleware/` | Filtros de requisição. Ex.: `GarantirUsuarioAtivo` | |
| `Console/Commands/` | Comandos Artisan. Ex.: `usuarios:criar-admin` | Regra de negócio (chamam Actions) |
| `Reports/` | Consultas SQL de leitura: `Roi`, `LinhaDoTempoFuncionario` (F1); relatórios mensais (F5) | Escrita |
| `Extracao/` | Cascata de extração ([ADR 4](../adr/0004-extracao-em-cascata.md)): `OrquestradorExtracao`, `CalculadoraConfianca`, `Extratores/` (`NfeXmlExtractor`, `PdfTextLayerExtractor`; `LocalVisionExtractor` na F4) ([README](../../backend/app/Extracao/README.md)) | Mudar status do documento, decidir ação a partir do texto extraído |
| `Jobs/` | `NormalizarDocumento` (fila `default`), `ExtrairDocumento` (fila `extracao`): só chamam Actions | Regra de negócio |
| `Privacy/` (F6) | `PiiMasker` e `SensitiveDataMasker` | |
| `Mcp/` (F6) | Servidor e tools MCP | Regra de negócio (chamam Actions) |

## Onde cada invariante é garantida
Tabela oficial na [Spec 00](../specs/00-visao-geral.md#5-invariantes-envolvidas). Cada garantia no código tem o marcador `[Invariante In]`. O que já existe na F1:

| # | Banco | Action | Teste | `invariantes:verificar` |
|---|---|---|---|---|
| I1 | `CHECK lancamentos_aprovado_tem_aprovador` | `AprovarLancamento` (exige `User` admin/revisor) | `TransicoesDeStatusTest`, `ConstraintsDoBancoTest` | ✅ |
| I3 | — (soma entre linhas; Q04.5) | `ValidarRateio`, `AprovarLancamento` | `LancamentoApiTest` | ✅ |
| I4 | — | `AprovarLancamento` | `TransicoesDeStatusTest` | ✅ |
| I5 | `NUMERIC(14,2)`, `CHECK lancamentos_valor_positivo_ou_ajuste` | `Dinheiro`, `DinheiroCast`, FormRequest (string) | `SemFloatEmDinheiroTest`, `DinheiroEPercentualTest` | ✅ (catálogo) |
| I7 | `periodos_fechados` (trigger na F5) | `GarantirCompetenciaAberta`, `CriarAjusteLancamento` | `TransicoesDeStatusTest` | F5 |
| I10 | — | `Roi::expressao()` (`NULLIF`) | `RoiTest` | (teste) |
| I1 (documentos) | — | `DocumentoStateMachine` (Jobs só pela porta `peloSistema`, que nunca chega a APROVADO/REJEITADO); `AprovarDocumento` aprova com o usuário da requisição | `DocumentoStateMachineTest`, `RevisaoDocumentoTest`, `StatusDocumentoSoPelaMaquinaTest` | — |
| I6 | `UNIQUE documentos.sha256`, índice único parcial `documentos_chave_acesso_unica` | `EnviarDocumento` (SHA-256 antes de gravar), `ExtrairDadosDocumento` (chave) | `EnvioDocumentoTest` | — |

## Dinheiro e rateio
- Coluna `NUMERIC(14,2)` → `DinheiroCast` → `Brick\Money\Money` → JSON `"123.45"`. Nunca `float`.
- Percentuais somados em **centésimos inteiros** (`Percentual`): 3334 + 3333 + 3333 = 10000.
- O valor de cada funcionário (com a sobra de centavos na maior parte, Spec 04 RN-11) vem da **view `partes_rateio`**, calculada no SQL num lugar só.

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
