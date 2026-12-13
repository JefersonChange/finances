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

## Pastas de `app/`

| Pasta | O que pertence | O que NÃO pertence |
|---|---|---|
| `Actions/` | Uma operação de negócio por classe, método `executar()`. Ex.: `AutenticarUsuario`, `CriarUsuario` | Código HTTP (Request, Response) |
| `Enums/` | Valores fixos do domínio: `PapelUsuario` (e, na F1, `StatusLancamento`...) | Lógica |
| `Models/` | Relações, casts e scopes do Eloquent | Regra de negócio, validação |
| `Http/Controllers/Api/V1/` | Recebe, chama Action, devolve Resource | `DB::`, regra de negócio (há teste de arquitetura que barra) |
| `Http/Requests/` | Validação de entrada (FormRequest), espelhada pelos schemas Zod do front | Regra de negócio |
| `Http/Resources/` | Formato do JSON de saída, campo a campo | Consultas |
| `Http/Middleware/` | Filtros de requisição. Ex.: `GarantirUsuarioAtivo` | |
| `Console/Commands/` | Comandos Artisan. Ex.: `usuarios:criar-admin` | Regra de negócio (chamam Actions) |
| `Reports/` (F5) | Consultas SQL dos relatórios | Escrita |
| `Extraction/` (F3) | Estratégias de extração | |
| `Privacy/` (F6) | `PiiMasker` e `SensitiveDataMasker` | |
| `Mcp/` (F6) | Servidor e tools MCP | Regra de negócio (chamam Actions) |

## Onde cada invariante é garantida
Ver a tabela da [Spec 00](../specs/00-visao-geral.md#5-invariantes-envolvidas). Cada garantia no código tem o marcador `[Invariante In]`.

## Filas
| Fila | Conexão | Workers | Timeout | Uso |
|---|---|---|---|---|
| `default` | `redis` | 1 a 3 | 60 s | Tarefas rápidas (normalização de documentos, F3) |
| `extracao` | `redis-extracao` | **1** | 300 s | Modelo local em CPU (F4). `retry_after` 330 s, maior que o timeout |

Configuração em `config/horizon.php` e `config/queue.php`, com o porquê em comentários `[Decisão]`.

## Qualidade
- `./vendor/bin/pint --test`: estilo (preset Laravel + `declare(strict_types=1)` obrigatório).
- `./vendor/bin/phpstan analyse`: Larastan no nível **max**. `tests/` fica fora porque o PHPStan não entende o `$this` das closures do Pest (comentário em `phpstan.neon`).
- `php artisan test`: Pest, no Postgres de verdade (banco `finances_testing`).
- `tests/Arch/`: regras de arquitetura como teste (strict types, Controllers sem `DB::`, Actions finais com `executar`).
