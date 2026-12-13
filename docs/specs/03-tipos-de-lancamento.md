# Spec 03: Tipos de lançamento

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F1 (API), F2 (tela) |
| Depende de | Spec 01 |
| ADRs relacionados | ADR 11 (documento anexo; extração sem tipo) |

## 1. Objetivo
Deixar o usuário definir **as próprias categorias** de gasto (CUSTO) e de retorno (RETORNO) e escolhê-las **no cadastro do lançamento**. O sistema e o modelo de extração nunca sugerem nem inferem tipo.

## 2. Escopo
- **Dentro:** CRUD de tipos, separação por direção, ativação/desativação.
- **Fora:** sugestão automática de tipo (fora da v1 e **proibida** na extração, [ADR 11](../adr/0011-documento-anexo-do-lancamento.md)), hierarquia de tipos (subcategorias). O comprovante não carrega tipo.

## 3. Atores e permissões
- `admin`: CRUD.
- `revisor`, `consulta`: leitura (Q01.1).
- Cliente MCP: `listar_tipos_lancamento` → `id`, `nome`, `direcao`.

## 4. Regras de negócio
- **RN-01:** Campos: `nome` (obrigatório, 2–80), `direcao` (`CUSTO` | `RETORNO`, obrigatório), `descricao` (opcional, até 500), `ativo` (padrão `true`).
- **RN-02:** Não podem existir dois tipos com o mesmo nome **na mesma direção**, ignorando maiúsculas, espaços nas pontas e acentos ("Salário" = "salario "). O mesmo nome pode existir nas duas direções.
- **RN-03:** A `direcao` de um tipo **não muda** depois que ele tem algum lançamento ou recorrência (409). Mudar a direção inverteria o sinal de números já aprovados.
- **RN-04:** Tipo com lançamento ou recorrência não é excluído; é desativado (409 no DELETE). Sem vínculos, pode excluir.
- **RN-05:** Tipo inativo não aparece em novos lançamentos e recorrências, mas continua nos relatórios.
- **RN-06:** A direção de um lançamento é **sempre** a do seu tipo. Não existe coluna `direcao` em `lancamentos` (evita duas fontes da verdade).
- **RN-07:** Nenhum tipo é criado automaticamente em produção. Os seeders de desenvolvimento criam tipos fictícios.
- **RN-08:** Extração, JSON Schema do modelo e tela de revisão de documento **não** têm campo de tipo nem de direção. O `tipo_id` só existe no lançamento, preenchido pela pessoa no formulário (Spec 04).

## 5. Invariantes envolvidas
Nenhuma diretamente. Base para I10 (ROI depende da direção correta).

## 6. Modelo de dados
`tipos_lancamento`: `id`, `nome varchar(80)`, `nome_normalizado varchar(80)` (minúsculo, sem acento, sem espaços nas pontas; preenchido pela aplicação), `direcao varchar(10) CHECK IN ('CUSTO','RETORNO')`, `descricao text NULL`, `ativo boolean`, timestamps.
- `UNIQUE(nome_normalizado, direcao)` — comentário: "RN-02: impede 'Salário' e 'salario' como tipos diferentes na mesma direção". [Decisão] O PROMPT pede `UNIQUE(nome, direcao)`; usar a coluna normalizada cumpre a mesma intenção e também pega diferenças de acento e caixa.
- `CHECK` de direção — comentário: "só existem duas direções; outra string quebraria o cálculo de ROI".

## 7. Contratos
- **API** (`/api/v1/tipos-lancamento`): `GET ?direcao=&ativo=`, `POST`, `PATCH /{id}`, `DELETE /{id}`. Erros: 422 (validação/duplicado), 403, 409 (RN-03, RN-04).
- **MCP:** `listar_tipos_lancamento`.
- **Eventos/Jobs:** nenhum.

## 8. Interface
- `TiposView` com duas abas, **Gasto** (CUSTO) e **Retorno** (RETORNO); a aba fica na URL (`?direcao=CUSTO`).
- Cada aba: `BaseDataTable` + botão Novo (admin). Modal com nome, descrição, ativo; a direção vem da aba.
- Estados: vazio ("Nenhum tipo de gasto cadastrado. Crie o primeiro."), carregando, erro, sem permissão (somente leitura).
- `useTiposStore` (Pinia) guarda a lista em cache; é invalidada após criar/editar.

## 9. Casos de borda e modos de falha
- Dois admins criam o mesmo nome ao mesmo tempo → o `UNIQUE` do banco barra o segundo; a API converte a violação em 422.

## 10. Critérios de aceite
- **RN-02:** Dado o tipo CUSTO "Salário", quando se cria CUSTO "salario", então 422; quando se cria RETORNO "Salário", então 201.
- **RN-03:** Dado um tipo com lançamento, quando se muda a direção, então 409.
- **RN-04:** Dado um tipo com lançamento, quando se exclui, então 409.
- **RN-05:** Dado um tipo inativo, quando se cria lançamento com ele, então 422.
- **RN-08:** Dado um documento extraído, quando se lê `extracao.campos`, então não existe chave `tipo`, `tipo_id` nem `direcao`.

## 11. Testes planejados
- Feature: CRUD, unicidade normalizada, mudança de direção bloqueada, exclusão bloqueada, inativo.
- Vitest: abas sincronizadas com a URL; store invalida cache.

## 12. Perguntas em aberto
Nenhuma.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Permissões fechadas (Q01.1); unicidade normalizada aceita | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F1: API completa (RN-01 a RN-06) com testes; RN-03/RN-04 conferem lançamentos (recorrências entram na F5) | Implementação da F1 |
| 2026-12-13 | F2: TiposView com abas Gasto/Retorno na URL, modal de criar/editar, useTiposStore como cache. Status → Implementada | Fim da F2 |
| 2026-12-13 | RN-08: extração e revisão não escolhem tipo (ADR 11) | Pedido do usuário |
