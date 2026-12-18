# ADR 11: Tipo primeiro; extração preenche o formulário; tipo só o humano escolhe

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-13 |
| Specs | 00, 03, 04, 05, 06, 07, 08 |

## Contexto

O PROMPT descrevia documento → extração → `AprovarDocumento` **criando** lançamentos (`origem = DOCUMENTO`), com tipo escolhido na revisão. Uma nota podia virar vários lançamentos.

O usuário classifica custo vs. retorno **no cadastro**, antes do arquivo. O modelo **não** escolhe tipo (Spec 03, Spec 07).

O fluxo de trabalho real do cadastro é:

1. Escolher o **tipo de custo** ou **tipo de retorno** daquele item (antes do [ADR 12](0012-controle-financeiro-por-item.md): funcionário).
2. Anexar o comprovante. Extração (XML, texto do PDF ou modelo local) preenche valor, data e descrição. O arquivo fica **ao lado**.
3. O humano confere, ajusta o que precisar e **salva**.

O lançamento só nasce no clique de salvar (rascunho). Conferir o anexo não aprova o lançamento (I1).

## Decisão

1. **No cadastro, o tipo é o primeiro passo.** Sem tipo o anexo fica bloqueado. Depois do arquivo, a extração sugere os campos e o comprovante fica visível ao lado. Sem arquivo ainda dá para lançar à mão, desde que o tipo esteja escolhido.
2. **A extração preenche o formulário de lançamento**, nunca o tipo nem a direção. Campos sugeridos: valor, data de competência (a partir da emissão), descrição (emitente/número). Antes de qualquer anexo, a competência já vem com a **data de hoje**; a emissão extraída substitui essa sugestão (Spec 04 RN-19). O humano altera o que quiser e só então salva.
3. **Tipo só o humano escolhe** no mesmo formulário (`CUSTO` ou `RETORNO`). O schema e o prompt da extração não têm `tipo`, `direcao` nem categoria.
4. **O lançamento nasce no salvar.** Até lá `documentos.lancamento_id` pode ser NULL. No `CriarRascunhoLancamento` os ids enviados são ligados ao rascunho. `origem` continua `FORM` (não existe `DOCUMENTO`).
5. **`AprovarDocumento` não cria nem aprova lançamento.** Só confere o comprovante (taxa de correção). Rejeitar o anexo não apaga o lançamento.
6. **Um lançamento, N comprovantes.** Depois de salvo, ainda dá para anexar mais em `POST /lancamentos/{id}/documentos`. O primeiro envio no cadastro é `POST /documentos`.
7. **Sem comprovante é aviso, não trava** (2026-12-17). Custo e retorno sem nenhum documento aparecem na tela Avisos, cada um com uma exclamação e o texto "Este lançamento não tem comprovante." Aprovar e fechar o mês não exigem arquivo (Spec 04 RN-20).
8. **A pessoa pode excluir o comprovante** (2026-12-17, Spec 05 RN-17) quando ele já está ligado a um gasto ou retorno. O lançamento fica. Sem vínculo, a exclusão é recusada. Mês fechado também recusa ([Invariante I7]).

## Alternativas

- **Comprovante antes do tipo.** Descartada: o cadastro começa pelo tipo de custo ou de retorno daquele item.
- **`AprovarDocumento` cria o lançamento** (PROMPT original). Descartada: mistura conferência fiscal com fato contábil e pedia tipo na revisão.
- **Modelo sugere custo vs. retorno.** Proibido na v1.
- **Bloquear aprovação ou fechamento de mês sem comprovante.** Descartada em 2026-12-17: a pessoa pediu só o aviso na tela Avisos.

## Consequências

- I1: só humano aprova lançamento; extração e conferência do anexo não contam.
- Relatórios leem só lançamentos `APROVADO`.
- I6 (duplicata) continua no arquivo.
- Documento órfão (extraído e nunca salvo) pode existir; a fila mostra. Não vira número de relatório.
- Lançamento sem documento continua válido. A tela Avisos só lista; não muda status nem o fechamento.
