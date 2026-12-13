# app/Actions

**O que pertence:** uma operação de negócio por classe (`final`, método público `executar`). É o único lugar com regra de negócio. Controllers, Jobs, comandos e tools MCP chamam estas classes.

**O que não pertence:** `Request`/`Response` HTTP, formatação de JSON (isso é Resource), validação de formato de entrada (isso é FormRequest).

**Exemplo:** `Auth/AutenticarUsuario` aplica o limite de tentativas e o bloqueio de usuário desativado; o `AuthController` só chama `executar()` e devolve um Resource.

Toda Action nova tem teste (CLAUDE.md), e o teste de arquitetura em `tests/Arch` exige `final` + `executar`.
