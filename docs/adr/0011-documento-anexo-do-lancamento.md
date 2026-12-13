# ADR 11: Documento é anexo do lançamento; o tipo só o humano escolhe

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-13 |
| Specs | 00, 03, 04, 05, 06, 07, 08 |

## Contexto

O PROMPT (seções 1, 6.6 e 8.4) descrevia um fluxo **documento → lançamento**: o usuário envia comprovantes soltos, a extração preenche um formulário, e `AprovarDocumento` **cria** um ou mais lançamentos (`origem = DOCUMENTO`), cada um com tipo e rateio escolhidos na revisão. Uma nota podia virar vários lançamentos (um por item ou agrupados por tipo).

Isso mistura duas coisas que o usuário trata como separadas:

1. **O que o comprovante é** (valor, data, emitente, itens) — dado fiscal, extraído.
2. **Como o valor entra na conta do funcionário** (tipo de gasto ou de retorno) — decisão do usuário no cadastro do lançamento.

O sistema já proíbe o modelo de sugerir categoria (Spec 03 RN, Spec 07 "fora da v1"). Mesmo assim a revisão pedia `tipo_id` por item e fazia o documento "nascer" o lançamento. Na prática, tipo e documento ficavam desconectados do jeito que a pessoa trabalha: ela já sabe se é gasto ou retorno quando vai lançar, e anexa o comprovante naquele lançamento.

## Decisão

1. **O lançamento é a entrada.** Quem cadastra escolhe o tipo (`CUSTO` ou `RETORNO`) no formulário de lançamento. Sem tipo não há lançamento.
2. **O documento é anexo.** Um lançamento pode ter vários comprovantes. Cada documento aponta para um `lancamento_id`. Não existe envio avulso de arquivo sem lançamento.
3. **A extração nunca vê tipo.** O schema e o prompt pedem só dados fiscais (`valor_total`, `data_emissao`, emitente, chave, itens…). Não há campo `tipo`, `direcao` nem categoria. O modelo não classifica gasto vs. retorno.
4. **Aprovar documento não cria nem aprova lançamento.** `AprovarDocumento` só confere o comprovante (marca o documento `APROVADO` e registra extraído vs. conferido para a taxa de correção). O lançamento continua rascunho até `AprovarLancamento` (I1). Rejeitar o documento não apaga o lançamento.
5. **A revisão lado a lado** mostra o anexo à esquerda e os campos extraídos à direita, com o tipo do lançamento **somente leitura**. Some o "modo de lançamento" (um / por item / agrupado por tipo). Itens extraídos servem para conferir a nota, não viram lançamentos.
6. **`origem = DOCUMENTO` sai da v1.** Lançamento criado na tela tem `origem = FORM`, mesmo com anexos. Restam `FORM`, `MCP`, `RECORRENTE`, `AJUSTE`.

O código da F3/F4 ainda segue o fluxo antigo. Esta decisão vale a partir do próximo pedido de implementação; até lá as specs descrevem o alvo, não o código.

## Alternativas

- **Manter documento como origem do lançamento** (PROMPT original). Descartada: o usuário já classifica o lançamento ao cadastrar e não quer que o modelo (nem a tela de revisão) escolha tipo.
- **Envio avulso + depois associar a um lançamento.** Descartada na v1: aumenta estados órfãos (documento sem tipo e sem lançamento). Upload só a partir do lançamento já criado (rascunho).
- **Um documento gerar vários lançamentos por item.** Descartada: cada lançamento tem um tipo; fatiar a nota é outro cadastro, não uma decisão da extração.

## Consequências

- I1 continua: só humano aprova lançamento; conferir o anexo não conta.
- Relatórios não mudam: continuam lendo só lançamentos `APROVADO`.
- Duplicata (I6) continua no arquivo (`sha256` / chave). Se o mesmo arquivo for anexado de novo, 409 com o documento existente (e o lançamento dele).
- A tela de envio avulso deixa de ser o caminho principal; a zona de anexos fica no formulário de lançamento; a fila permanece para acompanhar a extração.
- Implementação (quando pedida): migration `documentos.lancamento_id`, upload autenticado com esse id, Actions de revisão sem `CriarRascunhoLancamento`, testes e E2E do fluxo XML → relatório precisam partir de um lançamento já cadastrado.
