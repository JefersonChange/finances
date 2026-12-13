#!/bin/bash
# O QUE É: lembrete de gitroute no harness do Cursor, só neste projeto.
# POR QUE EXISTE: o equivalente Claude (UserPromptSubmit) injeta contexto
#   antes de cada prompt; aqui o mesmo texto entra em sessionStart e
#   beforeSubmitPrompt.
# QUEM USA: Cursor, via .cursor/hooks.json.
# VEJA TAMBÉM: .cursor/skills/gitroute/SKILL.md, AGENTS.md seção 1.
#
# [Decisão] sessionStart é o evento documentado com additional_context.
# beforeSubmitPrompt espelha o hook Claude; additional_context nele é
# aceito pelo cliente mesmo quando a doc lista só continue/user_message.
# continue: true nunca bloqueia o envio.

cat >/dev/null

printf '%s\n' '{"continue":true,"additional_context":"Se este pedido for mudar arquivos do repositório ou registrar um bug, ideia ou tarefa, use a skill gitroute antes de começar e abra a resposta com o bloco 🧭 Rota:. Se for só uma pergunta, ignore este lembrete."}'
