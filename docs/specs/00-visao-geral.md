# Spec 00: Visão geral

| Campo | Valor |
|---|---|
| Status | Aprovada |
| Fase | F0 |
| Depende de | nenhuma |
| ADRs relacionados | ADR 1, ADR 5, ADR 8, ADR 11, ADR 12 |

## 1. Objetivo
Dar a qualquer pessoa (principalmente um desenvolvedor iniciante) o mapa do sistema. O sistema é um **controle financeiro por item**: a pessoa cadastra o que quer acompanhar (um cartão de crédito, um curso de inglês, um carro, um contrato) e registra os custos e retornos de cada item, com os comprovantes anexados. Serve para **pessoa física** e para **pessoa jurídica** ([ADR 12](../adr/0012-controle-financeiro-por-item.md)). Esta spec mostra que problema ele resolve, quais são as peças, como os dados fluem e quais regras nunca podem ser quebradas. As outras specs detalham cada peça; esta só as liga.

## 2. Escopo
- **Dentro:** problema, fluxo geral, glossário mínimo, mapa das specs, invariantes I1 a I10, decisões já tomadas, o que está fora da v1.
- **Fora:** detalhes de cada área (ver a spec de cada uma em [SPECS.md](SPECS.md)).

## 3. Atores e permissões
| Ator | Quem é | Detalhe em |
|---|---|---|
| `admin` | Dono do sistema. Faz tudo, inclusive fechar mês e gerenciar usuários | Spec 01 |
| `revisor` | Confere comprovantes, cria e aprova lançamentos | Spec 01 |
| `consulta` | Só lê telas e relatórios | Spec 01 |
| Cliente MCP | Um modelo externo (o conector do Claude.ai) agindo **em nome de um usuário**; vê itens por id e nome, nunca CPF/CNPJ | Spec 12 |
| Sistema | Jobs (extração). **Nunca aprova nada** | Specs 05, 07 |

## 4. Regras de negócio
Esta spec não cria regras próprias. Ela registra as regras que atravessam o sistema inteiro:

- **RN-01:** Toda entrada (formulário, MCP) vira primeiro um **rascunho** (`RASCUNHO`). Só um humano transforma rascunho em fato (`APROVADO`). Ver [ADR 1](../adr/0001-proposta-vs-fato.md).
- **RN-02:** Todo número mostrado em tela, relatório ou resposta MCP sai de uma consulta SQL sobre lançamentos aprovados. Nunca de texto gerado por modelo. Ver [ADR 5](../adr/0005-numeros-via-sql.md).
- **RN-03:** O modelo de IA roda localmente, em CPU, e só é usado para extrair **dados fiscais** de documentos anexos (valor, data, emitente, itens). Nunca tipo nem direção (Spec 07, [ADR 11](../adr/0011-documento-anexo-do-lancamento.md)).
- **RN-04:** O sistema não sugere categorias. Os tipos de lançamento são definidos e escolhidos pelo usuário no cadastro do lançamento (Spec 03). O comprovante não classifica o lançamento.
- **RN-06:** Todo custo ou retorno pertence a **um item** (Spec 02). Não existe divisão de um lançamento entre itens; para dividir, cadastram-se dois lançamentos.
- **RN-05:** No cadastro de custo ou retorno o humano escolhe o **tipo primeiro**. O comprovante é opcional; se vier, a extração sugere valor, data e descrição e o arquivo fica ao lado. Sem comprovante, o lançamento aparece em Avisos e continua podendo ser aprovado (Spec 04 RN-20). O modelo nunca escolhe tipo. Conferir o anexo não cria nem aprova lançamento (Specs 04, 05, 08, [ADR 11](../adr/0011-documento-anexo-do-lancamento.md)).

## 5. Invariantes envolvidas
Todas. A tabela abaixo é a referência oficial; cada spec diz quais toca.

| # | Invariante | Spec dona |
|---|---|---|
| I1 | Nenhum lançamento `APROVADO` sem `aprovado_por` e `aprovado_em` | 04 |
| I2 | Nenhuma tool MCP aprova lançamentos; o MCP só cria `RASCUNHO` | 12 |
| I3 | Todo lançamento pertence a exatamente um item (antes: Σ rateio = 100) | 02, 04 |
| I4 | *Retirada* (era: todo aprovado tem rateio). O número fica reservado para não renumerar as outras | — |
| I5 | Dinheiro nunca é `float` | 04, 13 |
| I6 | Documento duplicado não entra duas vezes | 05 |
| I7 | Mês fechado não muda; correção vira `AJUSTE` no mês corrente | 10 |
| I8 | Números das respostas MCP vêm de SQL | 12 |
| I9 | Nenhum CPF/CNPJ válido sai nas respostas MCP | 11, 12 |
| I10 | ROI com investimento zero é `null` | 10 |

O comando `php artisan invariantes:verificar` (Spec 14) roda uma consulta por invariante verificável no banco e sai com código ≠ 0 se alguma retornar linhas.

## 6. Modelo de dados
Visão de alto nível (detalhes nas specs 02, 03, 04, 05, 10, 12):

```mermaid
erDiagram
    users ||--o{ lancamentos : "cria / aprova"
    tipos_lancamento ||--o{ lancamentos : classifica
    lancamentos ||--o{ documentos : anexa
    itens ||--o{ lancamentos : "tem custos e retornos"
    lancamentos ||--o| lancamentos : "ajusta"
    users ||--o{ periodos_fechados : fecha
```

## 7. Contratos
- **API:** REST em `/api/v1/...`, autenticação Sanctum SPA (cookie + CSRF), erros 422 no formato padrão do Laravel. Ver Spec 01.
- **MCP:** servidor `laravel/mcp`, 9 tools, nenhuma aprova nem exclui. Ver Spec 12.
- **Filas:** `default` (rápida) e `extracao` (1 worker, timeout 300 s). Ver Specs 05 e 07.

## 8. Interface
Mapa de telas (detalhe em cada spec):

| Tela | Spec |
|---|---|
| Login | 01 |
| Dashboard | 10 |
| Itens | 02 |
| Tipos de lançamento | 03 |
| Custos e retornos (por item) | 02, 04 |
| Documentos: comprovante no cadastro e fila de extração | 05 |
| Revisão lado a lado (conferir anexo) | 08 |
| Relatórios e fechamento | 10 |
| Configurações MCP | 12 |
| Auditoria | 01 |

## 9. Casos de borda e modos de falha
- Modelo local fora do ar: documentos vão para `FALHA` e podem ser revisados manualmente (Spec 05/07). O resto do sistema funciona.
- Redis fora do ar: uploads são aceitos, mas a extração não roda até a fila voltar (Spec 14).

## 10. Critérios de aceite
- **Dado** o repositório recém-clonado, **quando** alguém lê o `README.md` e esta spec, **então** encontra o link para cada spec, ADR e o glossário.

## 11. Testes planejados
Não se aplica diretamente: cada invariante é testada na spec dona.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q00.1:** uma instalação = um controle financeiro, de uma pessoa física ou de uma empresa (single-tenant); vários titulares ou empresas na mesma instalação ficam fora da v1. Nada no modelo de dados depende de ser PF ou PJ.
- **Q00.2:** na F0, `git init` com branch `main` e repositório **privado** no GitHub criado com `gh repo create --private` (o comando é mostrado e confirmado antes de rodar).

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q00.1 e Q00.2 respondidas; cliente MCP definido (Claude.ai) | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | F0: repositório, README, glossário e ADRs 1, 5 e 8 criados | Implementação da F0 |
| 2026-12-13 | RN-03 a RN-05: comprovante primeiro; extração preenche o formulário; tipo só o humano (ADR 11) | Pedido do usuário |
| 2026-12-17 | RN-05: comprovante opcional; falta de arquivo vira aviso, sem bloquear aprovação | Pedido do usuário |
| 2026-12-13 | **Controle financeiro por item** (ADR 12): funcionários → itens, PF ou PJ; RN-06; I3 redefinida, I4 retirada; diagrama sem rateio e sem recorrência. Status → Em revisão | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Status → Aprovada (mudança de escopo, ADR 12) | Aprovação explícita do usuário |
