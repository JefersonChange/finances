# Spec 02: Itens

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | FI (substitui Funcionários, implementada em F1/F2) |
| Depende de | Spec 01 |
| ADRs relacionados | [ADR 12](../adr/0012-controle-financeiro-por-item.md) |

## 1. Objetivo
Cadastrar os **itens** cujo custo e retorno o sistema acompanha. Um item é qualquer coisa que a pessoa queira controlar: um cartão de crédito, um curso de inglês, um carro, um imóvel alugado ou um contrato de cliente. O mesmo sistema serve para **pessoa física** (finanças da casa) e para **pessoa jurídica** (finanças de uma empresa).

> **Antes (até a F5):** esta spec cadastrava **funcionários**, com CPF cifrado, cargo e datas de admissão e desligamento. O [ADR 12](../adr/0012-controle-financeiro-por-item.md) explica por que o produto passou a ser genérico.

## 2. Escopo
- **Dentro:** cadastro, edição, ativação e desativação, exclusão sem vínculos, lista com filtros, detalhe com linha do tempo e gráfico próprio.
- **Fora:**
  - **Dono do item (titular).** Uma instalação é o controle financeiro de **uma** pessoa ou de **uma** empresa (Spec 00 Q00.1), por isso o item não tem titular, CPF nem CNPJ.
  - **Categoria obrigatória do item.** Quem classifica o movimento de dinheiro continua sendo o **tipo do lançamento** (Spec 03). O item pode ter um **grupo** opcional (Spec 16, ADR 13): Educação, Moradia e outros. Sem grupo, o item continua válido.
  - **Integração com banco ou operadora de cartão.** Não se importa extrato.
  - Os números do gráfico vêm da Spec 10.

## 3. Atores e permissões
- `admin`: cadastro completo (criar, editar, desativar e excluir).
- `revisor`, `consulta`: leitura.
- `admin`, `revisor`, `consulta`: **Custos** e **Retornos** abrem as listas do item (Spec 04).
- `admin`, `revisor`: **Adicionar custo** e **Adicionar retorno** a partir do item (Spec 04).
- Cliente MCP: `listar_itens` devolve `id`, `nome` e `ativo` (Spec 12).

## 4. Regras de negócio
- **RN-01:** Campos:
  - `nome`: obrigatório, 3–150 caracteres.
  - `descricao`: opcional, até 500 caracteres.
  - `ativo`: padrão `true`.
  - `grupo_id`: opcional. Ausente ou null = item sem grupo (Spec 16 RN-01).
- **RN-02:** Não podem existir dois itens com o mesmo nome. A comparação ignora maiúsculas, acentos e espaços nas pontas: "Cartão Nubank" e " cartao nubank " são o mesmo item (422, "Já existe um item com esse nome").
- **RN-03:** Um item pode ter **custos e retornos**, só custos ou só retornos. O item não tem direção; quem tem direção é o tipo do lançamento (Spec 03).
- **RN-04:** O admin pode excluir um item. A exclusão é **definitiva**: somem o item, os lançamentos e os comprovantes (arquivos inclusive). A tela pede um checkbox de ciência e a API exige `confirmado: true`. [Invariante I7] se algum lançamento cai em mês fechado, a exclusão é recusada (409) e nada some; nesse caso o caminho é desativar o item.
- **RN-05:** Item inativo não recebe lançamento **novo** (422). Ele continua em relatórios e históricos, e os rascunhos que ele já tinha ainda podem ser aprovados.
- **RN-06:** Busca da lista: por nome (contém, sem diferenciar maiúscula ou acento) e por `ativo`.
- **RN-07:** O nome do item é texto livre e pode conter o nome de uma pessoa (ex.: "Curso de inglês da Ana"). O masker não detecta nomes (ADR 3, escrito na F6); por isso a tela de cadastro mostra a dica "Evite dados pessoais no nome".

## 5. Invariantes envolvidas
- **I3:** todo lançamento pertence a exatamente um item (Spec 04). Esta spec garante que o item não some enquanto tiver lançamentos (RN-04 + FK `RESTRICT`).
- **I9:** o item não guarda CPF nem CNPJ. O `McpItemResource` expõe só `id`, `nome` e `ativo`.

## 6. Modelo de dados
`itens`:
| Coluna | Tipo | Por quê |
|---|---|---|
| `id` | bigint PK | |
| `nome` | varchar(150) | |
| `nome_normalizado` | varchar(150) `UNIQUE` | `lower(unaccent(trim(nome)))`, gravado pela Action. Comentário: "impede item duplicado que só muda maiúscula, acento ou espaço (RN-02)" |
| `descricao` | varchar(500) NULL | |
| `ativo` | boolean default true | |
| `grupo_id` | bigint NULL, FK `grupos` RESTRICT | classificação opcional (Spec 16 RN-01). Null = sem grupo |
| `created_at/updated_at` | timestamptz | |

Índices: `(ativo, nome)` para a lista padrão; `lower(unaccent(nome))` para a busca da RN-06 ("joao" acha "João"). A extensão `unaccent` já existe (Spec 02 antiga, Q02.3).

**Saída das tabelas antigas** (fase FI, só migrations novas; nenhuma migration commitada é editada):
1. Cria `itens` e copia cada funcionário como um item: `nome` = nome do funcionário, `descricao` = cargo, `ativo` = ativo.
2. `lancamentos.item_id`: recebe o funcionário de **maior percentual** no rateio (empate: menor `funcionario_id`). Um rascunho sem rateio recebe o item "A classificar", criado pela migration.
3. Depois de preenchida, `item_id` passa a `NOT NULL`. Em seguida saem `rateios`, a view `partes_rateio` e `funcionarios`; o CPF cifrado é apagado junto, o que é bom para a privacidade.
4. [Decisão] Um lançamento que estava dividido entre vários funcionários fica **inteiro** no item principal. Aceitável porque os dados atuais são fictícios (seed). O comentário da migration avisa isso.
5. [Decisão] **Com mês fechado, a conversão é recusada** e nada muda. O snapshot de um mês fechado guarda os números no formato antigo (por funcionário, com rateio), e o `invariantes:verificar` recalcula esse snapshot e compara o hash (I7). Depois da conversão o recálculo sairia por item, e a I7 acusaria todo mês fechado para sempre. Converter e reescrever os snapshots exigiria desligar o trigger da I7, que é exatamente o que a invariante proíbe. Como os dados são fictícios, a saída é uma base nova (`migrate:fresh --seed`). Migration: `2026_12_17_100000_funcionarios_viram_itens.php` (sem `down()`: volta só por backup).
6. Nome repetido depois de normalizado (ex.: "Ana" e " ana ") ganha o id no fim (`ana (#3)`) para respeitar o `UNIQUE`. Os itens são criados na ordem dos funcionários, então a conversão é reproduzível.

## 7. Contratos
- **API** (`/api/v1/itens`):
  - `GET /` filtros `?nome=&ativo=&page=&per_page=` → 200 paginado `ItemResource`.
  - `GET /{id}` → 200 · 404.
  - `POST /` → 201 · 422 (validação, nome duplicado) · 403.
  - `PATCH /{id}` → 200 · 422 · 403.
  - `DELETE /{id}` corpo `{confirmado: true}` → 204 · 422 sem confirmação · 409 se houver lançamento em mês fechado (I7) · 403.
  - `GET /{id}/linha-do-tempo?de=&ate=` → lançamentos aprovados do item.
- **MCP:** `listar_itens` (Spec 12).
- **Eventos/Jobs:** nenhum.

## 8. Interface
- **Menu:** "Itens", no lugar de "Funcionários".
- **Lista** (`ItensView`, dentro de `KeepAlive`):
  - Filtros sincronizados com a URL (`useFilters`).
  - `BaseDataTable<Item>` com slot para a coluna "Ativo".
  - Cada linha tem **Custos** e **Retornos**, que abrem as listas do item (editar, aprovar, rejeitar, desaprovar).
  - Para admin e revisor, cada linha também tem **Adicionar custo** e **Adicionar retorno**.
  - Estados:
    - vazio sem filtro: "Nenhum item cadastrado. Ex.: cartão de crédito, curso, carro", com o botão Novo para admin;
    - vazio com filtro: "Nenhum resultado";
    - carregando: skeleton;
    - erro: mensagem e "tentar de novo".
- **Formulário:**
  - Campos: nome, descrição, grupo (opcional) e ativo; validação Zod espelhando o FormRequest; erros 422 mapeados nos campos.
  - `useUnsavedChanges` ao sair.
  - Dica da RN-07 abaixo do nome.
- **Detalhe:**
  - Cabeçalho com atalhos **Custos** e **Retornos** (listas do item, Spec 04).
  - Cards de investimento, retorno, saldo e ROI do período, que vêm de SQL (Spec 10).
  - Linha do tempo de lançamentos aprovados e gráfico de evolução (`Suspense`).
- **Sem permissão:** os botões de edição ficam ocultos, e o acesso direto à rota de edição mostra a página 403.

## 9. Casos de borda e modos de falha
- Item só com custos (ex.: cartão de crédito): o ROI é −100% quando o investimento é maior que zero e nada voltou. A tela mostra o número, sem esconder.
- Item só com retornos (ex.: aluguel recebido): o investimento é zero e o ROI é `null`, exibido como "—" (I10).
- Renomear um item muda o nome em relatórios futuros. Os snapshots de meses fechados guardam o nome da época (Spec 10).

## 10. Critérios de aceite
- **RN-02:** Dado o item "Cartão Nubank", quando se cadastra " cartao nubank ", então recebe 422.
- **RN-03:** Dado o item "Curso de inglês", quando se lança um custo "Mensalidade" e um retorno "Reembolso da empresa", então os dois aparecem no detalhe do item.
- **RN-04:** Dado um item com lançamento em mês aberto, quando o admin confirma a exclusão, então o item e o lançamento saem. Sem `confirmado`, recebe 422. Com lançamento em mês fechado, recebe 409 e nada some.
- **RN-05:** Dado um item inativo, quando se cria um lançamento novo para ele, então recebe 422.
- **RN-06:** Dado "Manutenção do carro", quando se busca "manutencao", então ele aparece.
- **Saída das tabelas antigas:** dado um lançamento rateado 70% para Ana e 30% para Bruno, quando a migration roda, então ele pertence ao item "Ana", e `rateios` e `funcionarios` não existem mais.

## 11. Testes planejados
- Feature: cadastro por papel, nome duplicado normalizado, exclusão com vínculo, item inativo recusado, busca sem acento.
- Migration: teste que monta o estado antigo (funcionários + rateios) e confere o resultado da conversão.
- Vitest: schema Zod do item; `ItensView` (estados vazio, erro e ações por papel).

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q02.4:** uma instalação = um controle financeiro (de uma pessoa física ou de uma empresa); sem cadastro de titular.
- **Q02.5 (revogada em 2026-12-17, ADR 13):** o item pode ter um grupo opcional. Quem classifica o movimento (custo ou retorno) continua sendo o tipo do lançamento. Sem grupo, o item é válido.
- **Q02.6:** item sem direção; aceita custos e retornos (RN-03).
- Q02.1 a Q02.3 (funcionário: centro de custo, `desligado_em`, `unaccent`) ficam no histórico. Só o `unaccent` continua em uso.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação (Funcionários) | Fase S |
| 2026-12-12 | Q02.1–Q02.3 decididas; `desligado_em`; primeiro nome no MCP | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F1: API de funcionários com testes | Implementação da F1 |
| 2026-12-13 | F2: telas de funcionários. Status → Implementada | Fim da F2 |
| 2026-12-13 | **Funcionários → Itens** (ADR 12): controle financeiro genérico para pessoa física ou jurídica; sem CPF, cargo nem datas; nome único normalizado; plano de saída das tabelas antigas. Status → Em revisão | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Status → Aprovada (mudança de escopo, ADR 12) | Aprovação explícita do usuário |
| 2026-12-13 | Fase FI: tabela `itens`, API `/itens`, telas (Itens, formulário, detalhe, Custos/Retornos do item), migration de conversão testada. Seção 6 ganha os itens 5 (conversão recusada com mês fechado, I7) e 6 (nome repetido). Status → Implementada | Implementação da FI |
| 2026-12-17 | Q02.5 revogada: `grupo_id` opcional (Spec 16, ADR 13). O tipo do lançamento segue classificando o movimento | Pedido do usuário, confirmado antes de codar |
| 2026-12-17 | RN-04: exclusão definitiva em cascata com checkbox; mês fechado continua 409 (I7) | Pedido do usuário |
| 2026-12-17 | Lista de itens: links Custos e Retornos para todo papel; Adicionar continua só para admin e revisor | Pedido do usuário |
