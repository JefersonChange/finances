# Spec 16: Grupos

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | fora das fases F0–F7 (pedido direto) |
| Depende de | Spec 02 |
| ADRs relacionados | [ADR 13](../adr/0013-grupo-opcional-do-item.md), [ADR 12](../adr/0012-controle-financeiro-por-item.md) |

## 1. Objetivo

Deixar a pessoa juntar itens parecidos (um curso e um material escolar em Educação) e reconhecer esse conjunto por uma cor, sem obrigar todo item a participar.

## 2. Escopo

- **Dentro:** tabela `grupos`, vínculo opcional no item, seed com quatro grupos, cadastro na tela (criar, editar nome e cor, excluir sem itens) e a tool MCP `listar_grupos`.
- **Fora:**
  - Tool MCP que cria, edita ou exclui grupo. [Invariante I2] proíbe tool de excluir. Quem muda o cadastro é uma pessoa, na tela.
  - O grupo sugerir tipo de lançamento, ou o modelo preencher o grupo.

## 3. Atores e permissões

- `admin`: cria, edita (nome e cor) e exclui grupo sem itens.
- `revisor`, `consulta`: só leem.
- Cliente MCP: `listar_grupos` devolve `id`, `nome` e `cor`. Não cria, não edita e não exclui (I2).

## 4. Regras de negócio

- **RN-01:** Um item pode ter um grupo. `grupo_id` ausente ou null é válido.
- **RN-02:** O grupo aponta para uma linha que existe. Id desconhecido recebe 422. A FK é `RESTRICT`: apagar o grupo não apaga o item, e não apaga o grupo enquanto algum item apontar para ele.
- **RN-03:** Não podem existir dois grupos com o mesmo nome. A comparação ignora maiúsculas, acentos e espaços nas pontas: "Educação" e " educacao " são o mesmo grupo.
- **RN-04:** A cor é hexadecimal `#RRGGBB`. A tela oferece um painel (cores prontas e o seletor do navegador). O banco guarda maiúsculas (`#1D4ED8`). Outro texto recebe 422.
- **RN-05:** Todo papel lê. Só o admin cria, edita e exclui.
- **RN-06:** O seed de desenvolvimento cria, se ainda não existirem: Educação `#1D4ED8`, Moradia `#047857`, Alimentação `#C2410C`, Assinaturas `#6D28D9`. Rodar o seed de novo não duplica.
- **RN-07:** O admin exclui o grupo e, se confirmado, também os itens dele (mesma cascata da Spec 02 RN-04). Sem `confirmado`, 422. Mês fechado em qualquer item, 409 e nada some. O nome tem 3–80 caracteres.

## 5. Invariantes envolvidas

Nenhuma de I1 a I10 muda. O grupo não aprova lançamento, não guarda dinheiro e não guarda CPF.

## 6. Modelo de dados

`grupos`:

| Coluna | Tipo | Por quê |
|---|---|---|
| `id` | bigint PK | |
| `nome` | varchar(80) | o que a pessoa lê |
| `nome_normalizado` | varchar(80) UNIQUE | impede duplicata que só muda maiúscula, acento ou espaço (RN-03) |
| `cor` | char(7) | `#` + 6 dígitos. CHECK `grupos_cor_hex` exige `^#[0-9A-F]{6}$` (RN-04) |
| `created_at` / `updated_at` | timestamptz | quando o grupo nasceu e quando a cor mudou |

`itens.grupo_id`: bigint NULL, FK `grupos` ON DELETE RESTRICT (RN-01 e RN-02).

## 7. Contratos

- **API:**
  - `GET /api/v1/grupos` → 200, lista sem paginação: `id`, `nome`, `cor`, `created_at`, `updated_at`.
  - `GET /api/v1/grupos/{id}` → 200 · 404.
  - `POST /api/v1/grupos` com `{ "nome", "cor" }` → 201 · 422 · 403.
  - `PATCH /api/v1/grupos/{id}` com o grupo completo (`nome` e `cor`) → 200 · 422 · 403.
  - `DELETE /api/v1/grupos/{id}` corpo `{confirmado: true}` → 204 · 422 sem confirmação · 409 se algum item tem lançamento em mês fechado · 403.
  - `POST` e `PATCH /api/v1/itens` aceitam `grupo_id` nullable.
- **MCP:** `listar_grupos` (`busca?`) → `{grupos: [{id, nome, cor}]}`. Sem tool de escrita.
- **Eventos/Jobs:** nenhum.

## 8. Interface

- **Menu:** "Grupos".
- **Tela Grupos:** tabela com nome e cor. Admin vê Novo, Editar e Excluir. O modal tem o nome e o painel de cores; salvar grava os dois. Consulta só lê. Estados: carregando, erro com "tentar de novo", vazio explicando o seed.
- **Formulário do item:** select Grupo com a opção "Nenhum" e um link para a tela de grupos.
- **Lista e detalhe do item:** nome do grupo com a bolinha da cor, ou "—" / "Sem grupo".

## 9. Casos de borda e modos de falha

- Cor `#c2410c` (minúscula) é aceita e gravada como `#C2410C`.
- Trocar a cor de Educação muda a bolinha de todos os itens desse grupo, porque a cor não está copiada no item.
- Seed numa base que já tem tipos de lançamento ainda cria os grupos que faltarem, e não recria itens.

## 10. Critérios de aceite

- **RN-01:** Dado um item sem `grupo_id`, quando se cadastra, então `grupo_id` fica null.
- **RN-02:** Dado um `grupo_id` que não existe, quando se cadastra o item, então recebe 422.
- **RN-03:** Dado o grupo "Educação", quando se cria " educacao ", então a Action recusa.
- **RN-04:** Dado um grupo, quando o admin envia `cor: "#c2410c"`, então o banco fica `#C2410C`. "laranja" recebe 422.
- **RN-05:** Dado um usuário consulta, quando tenta criar ou excluir um grupo, então recebe 403, e a lista continua visível.
- **RN-07:** Dado um grupo com item em mês aberto, quando o admin confirma, então o grupo e o item saem. Sem confirmação, 422.
- **RN-06:** Dado um banco vazio, quando o seed roda, então existem os quatro grupos com as cores desta spec, o "Curso de inglês" fica em Educação e o "Carro" fica sem grupo.

## 11. Testes planejados

- Feature Pest: `tests/Feature/Grupos/GrupoApiTest.php` (RN-01 a RN-06).
- Vitest: schema Zod do item com `grupo_id` null; painel emite `#RRGGBB`.

## 12. Perguntas em aberto

Nenhuma. O usuário confirmou em 2026-12-17: grupo opcional, campos `id`, `nome`, datas e `cor`, painel que grava hexadecimal.

## 13. Histórico

| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-17 | Criação. Status → Implementada | Pedido do usuário, com a Q02.5 revogada na mesma entrega (ADR 13) |
| 2026-12-17 | CRUD na tela e tool `listar_grupos`. Excluir grupo em uso devolve 409. O MCP não exclui (I2) | Pedido do usuário |
