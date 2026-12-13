# services/api

**O que pertence:** as funções que falam HTTP com o backend, uma por operação, tipadas (`entrar()`, `buscarUsuarioAtual()`), e o cliente Axios único (`cliente.ts`) com o tratamento global de 401/419.

**O que não pertence:** estado (isso é store), regras de tela, componentes. Fora desta pasta ninguém importa o Axios (lint, Spec 13 RN-03).

**Exemplo:** `const usuario = await buscarUsuarioAtual()`. Para saber o status de um erro em outra camada: `statusHttp(erro)` de `erros.ts`.
