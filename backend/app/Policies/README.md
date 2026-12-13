# app/Policies

**O que pertence aqui:** uma Policy por model, com um método por ação, seguindo a **matriz da [Spec 01](../../../docs/specs/01-autenticacao-e-papeis.md) (seção 3)**. O Laravel encontra a Policy pelo nome (`Lancamento` → `LancamentoPolicy`).

**Divisão de trabalho:**
- A **Policy** decide **quem** pode (papel). Negar = 403.
- A **Action** decide **se o estado permite** (é rascunho? o mês está aberto?). Negar = 409.

**Onde é chamada:** no `authorize()` dos FormRequests (criar/editar: roda antes da validação, então quem não pode recebe 403 mesmo com corpo vazio) e com `Gate::authorize()` nos Controllers.

**Teste:** `tests/Feature/Autorizacao/MatrizDePermissoesTest.php` percorre a matriz inteira (endpoint × papel).
