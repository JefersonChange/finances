# ADR 13: Grupo opcional do item

| Campo | Valor |
|---|---|
| Status | Aceito (confirmado pelo usuário em 2026-12-17) |
| Data | 2026-12-17 |
| Specs | 02, 16 |

## Contexto

O [ADR 12](0012-controle-financeiro-por-item.md) dizia que o item não tem categoria: quem classifica o dinheiro é o tipo do lançamento (Anuidade, Mensalidade, Cashback). A Spec 02 registrou isso na Q02.5.

O usuário quer agrupar itens parecidos (um curso em Educação, um apartamento em Moradia) sem obrigar todo item a ter esse rótulo, e quer uma cor em hexadecimal para reconhecer o grupo na tela.

## Decisão

1. **Grupo é classificação do item, e é opcional.** `itens.grupo_id` aceita NULL. Um item sem grupo continua válido.
2. **O tipo do lançamento não muda de papel.** Ele continua dizendo se o movimento é custo ou retorno e qual é o nome desse movimento. O grupo não sugere tipo, nem o modelo preenche o grupo.
3. **A cor fica no grupo**, no formato `#RRGGBB` (maiúsculas no banco). A tela tem um painel para escolher a cor; o valor gravado é o hexadecimal, não um nome de cor.
4. **O cadastro do grupo é na tela** (criar, editar nome e cor, excluir quando nenhum item usa). O seed ainda cria os quatro iniciais.
5. **Apagar um grupo em uso, com confirmação, apaga também os itens** (cascata da Spec 02 RN-04). Sem confirmação, 422. Mês fechado continua recusado (I7).
6. **O MCP só lista grupos** (`listar_grupos`: `id`, `nome`, `cor`). [Invariante I2] não existe tool de excluir. `listar_itens` continua sem o grupo.

## Alternativas

- **Manter a Q02.5 e não ter grupo.** Descartada: o usuário pediu o agrupamento e confirmou a mudança da regra.
- **Usar o tipo do lançamento como grupo do item.** Descartada: o tipo classifica um lançamento (e tem direção). O grupo classifica o item inteiro, que aceita custos e retornos ao mesmo tempo.
- **Cor no item, em vez de no grupo.** Descartada: a cor identifica o grupo. Dois itens de Educação devem mostrar a mesma cor.
- **Grupo obrigatório.** Descartada: o usuário pediu o vínculo opcional. Cartão e carro, no seed, ficam sem grupo.

## Consequências

- A Q02.5 da Spec 02 fica revogada. O item 5 do ADR 12 aponta para este ADR.
- Migration nova (`grupos` + `itens.grupo_id`). Nenhuma migration antiga é editada.
- Formulário de item ganha o campo Grupo. A tela Grupos faz o cadastro (nome, cor, exclusão). O MCP lista os grupos e não os apaga (I2).
