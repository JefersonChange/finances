# Spec 02: Funcionários

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F1 (API), F2 (telas) |
| Depende de | Spec 01 |
| ADRs relacionados | — |

## 1. Objetivo
Cadastrar as pessoas cujo custo e retorno o sistema acompanha, protegendo o CPF (dado pessoal) e permitindo achar um funcionário pelo CPF sem guardá-lo em texto puro.

## 2. Escopo
- **Dentro:** cadastro, edição, ativação/desativação, lista com filtros, detalhe com linha do tempo e gráfico próprio.
- **Fora:** folha de pagamento, encargos calculados automaticamente, vínculo funcionário ↔ usuário do sistema. Números do gráfico vêm da Spec 10.

## 3. Atores e permissões
- `admin`: CRUD completo e vê CPF completo.
- `revisor`, `consulta`: leitura (CPF mascarado como `***.456.789-**`).
- Cliente MCP: `listar_funcionarios` devolve só `id`, `nome_exibicao` (primeiro nome + id, ex.: `Ana (#12)`), `cargo`, `ativo` (Spec 12).

## 4. Regras de negócio
- **RN-01:** Campos: `nome` (obrigatório, 3–150), `cpf` (obrigatório, DV válido), `cargo` (obrigatório, até 100), `centro_custo` (opcional, texto livre, até 50), `admitido_em` (obrigatório, não futura), `desligado_em` (opcional, ≥ `admitido_em`), `ativo` (padrão `true`).
- **RN-02:** CPF é normalizado para 11 dígitos (sem pontuação) antes de validar, cifrar e gerar o hash.
- **RN-03:** CPF é guardado cifrado (cast `encrypted`) **e** como `cpf_hash = HMAC-SHA256(cpf_normalizado, chave dedicada)`. O hash serve para unicidade e busca exata. [Decisão] HMAC com chave, e não SHA-256 puro, porque só existem ~10⁹ CPFs possíveis e um hash sem chave seria quebrado por força bruta em minutos.
- **RN-04:** Não podem existir dois funcionários com o mesmo CPF (422 com mensagem "CPF já cadastrado").
- **RN-05:** Funcionário **não é excluído** se tiver algum rateio ou recorrência; ele é desativado. Sem vínculos, o admin pode excluir.
- **RN-06:** Funcionário inativo não aparece como opção em **novos** rateios e recorrências, mas continua em relatórios e históricos.
- **RN-07:** Busca da lista: por nome (contém, sem diferenciar maiúscula/acento), por CPF (exato, via hash), por cargo, centro de custo e ativo.
- **RN-08:** CPF nunca aparece em logs, auditoria ou respostas MCP (Spec 11).
- **RN-09:** Preencher `desligado_em` desativa o funcionário (`ativo = false`) e encerra as recorrências dele: o `fim` de cada recorrência passa a ser, no máximo, `desligado_em` (Spec 09).
- **RN-10:** O primeiro nome usado no MCP é a primeira palavra de `nome` (Spec 12).

## 5. Invariantes envolvidas
- **I9:** o `McpFuncionarioResource` não tem o campo `cpf` (minimização na origem).

## 6. Modelo de dados
`funcionarios`:
| Coluna | Tipo | Por quê |
|---|---|---|
| `id` | bigint PK | |
| `nome` | varchar(150) | |
| `cpf` | text | Cifrado pela aplicação (`encrypted`); texto porque o cifrado é maior que 11 caracteres |
| `cpf_hash` | char(64) `UNIQUE` | Comentário: "impede CPF duplicado sem guardar o CPF em claro (RN-04)" |
| `cargo` | varchar(100) | |
| `centro_custo` | varchar(50) NULL | Texto livre na v1 (Q02.1) |
| `ativo` | boolean default true | |
| `admitido_em` | date | |
| `desligado_em` | date NULL, `CHECK (desligado_em IS NULL OR desligado_em >= admitido_em)` | Comentário: "ninguém é desligado antes de ser admitido" |
| `created_at/updated_at` | timestamptz | |

Índices: `(ativo, nome)` para a lista padrão; extensão `unaccent` habilitada numa migration e índice em `lower(unaccent(nome))` para a busca da RN-07 ("Joao" acha "João").

## 7. Contratos
- **API** (`/api/v1/funcionarios`):
  - `GET /` filtros `?nome=&cpf=&cargo=&centro_custo=&ativo=&page=&per_page=` → 200 paginado `FuncionarioResource` (`cpf` mascarado ou completo conforme papel).
  - `GET /{id}` → 200 · 404.
  - `POST /` → 201 · 422 (validação, CPF inválido/duplicado) · 403.
  - `PATCH /{id}` → 200 · 422 · 403.
  - `DELETE /{id}` → 204 · 409 se tiver vínculos (RN-05) · 403.
  - `GET /{id}/linha-do-tempo?de=&ate=` → lançamentos aprovados com o percentual do rateio deste funcionário.
- **MCP:** `listar_funcionarios` (Spec 12).
- **Eventos/Jobs:** nenhum.

## 8. Interface
- **Lista** (`FuncionariosView`, dentro de `KeepAlive`): filtros sincronizados com a URL (`useFilters`), `BaseDataTable<Funcionario>` com slot para a coluna "Ativo" e, para admin e revisor, os botões **Adicionar custo** e **Adicionar retorno** em cada linha. Estados: vazio sem filtro ("Nenhum funcionário cadastrado" + botão Novo para admin), vazio com filtro ("Nenhum resultado"), carregando (skeleton), erro (mensagem + tentar de novo).
- **Formulário** (modal ou página): `BaseInput`, máscara de CPF, validação Zod espelhando o FormRequest; erros 422 mapeados nos campos. `useUnsavedChanges` ao sair.
- **Detalhe**: cabeçalho com atalhos **Custos** e **Retornos** (listas do funcionário, Spec 04), linha do tempo de lançamentos aprovados, gráfico de evolução (`Suspense`).
- Sem permissão: botões de edição ocultos; acesso direto à rota de edição → página 403.

## 9. Casos de borda e modos de falha
- `APP_KEY` trocada → CPFs cifrados ficam ilegíveis. A chave do HMAC (`CPF_HASH_KEY`) é separada da `APP_KEY` e o README avisa para guardar as duas.
- CPF com todos os dígitos iguais (`111.111.111-11`) passa no cálculo de DV mas é inválido → rejeitar explicitamente.

## 10. Critérios de aceite
- **RN-03:** Dado um funcionário criado, quando se lê a linha no banco, então a coluna `cpf` não contém os 11 dígitos em claro e `cpf_hash` tem 64 caracteres.
- **RN-04:** Dado um funcionário com CPF X, quando se cadastra outro com X formatado de outro jeito, então recebe 422.
- **RN-05:** Dado um funcionário com rateio, quando o admin tenta excluí-lo, então recebe 409 e ele continua no banco.
- **RN-06:** Dado um funcionário inativo, quando se cria um rateio novo para ele, então recebe 422.
- **Q01.2:** Dado um `revisor`, quando busca um funcionário, então o CPF vem mascarado.
- **RN-07:** Dado "João", quando se busca "joao", então ele aparece.
- **RN-09:** Dado um funcionário com recorrência sem fim, quando se preenche `desligado_em`, então ele fica inativo e a recorrência ganha `fim = desligado_em`.

## 11. Testes planejados
- Unitário: validador de CPF (válido, DV errado, dígitos repetidos, com/sem pontuação).
- Feature: CRUD por papel, duplicado, exclusão com vínculo, busca por CPF via hash, CPF mascarado por papel.
- Vitest: utilitário `validarCpf`, máscara de CPF, schema Zod.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q02.1:** centro de custo é texto livre na v1.
- **Q02.2:** existe `desligado_em` (RN-09).
- **Q02.3:** extensão `unaccent` habilitada para a busca por nome.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q02.1–Q02.3 decididas; `desligado_em`; primeiro nome no MCP | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F1: API completa (RN-01 a RN-08, RN-10) com testes. RN-09 parcial: desligar desativa; encerrar recorrências entra na F5, junto com a tabela delas. RN-05 confere rateios; recorrências entram na F5. [Decisão] PATCH recebe o funcionário completo | Implementação da F1 |
| 2026-12-13 | F2: FuncionariosView (filtros na URL, KeepAlive), FuncionarioFormView (Zod espelhado, máscara de CPF, 422 nos campos, useUnsavedChanges), FuncionarioDetalheView (linha do tempo). O gráfico do detalhe fica para a F5 (Spec 10). Status → Implementada | Fim da F2 |
