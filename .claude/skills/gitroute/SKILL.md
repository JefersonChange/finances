---
name: gitroute
description: Use antes de começar qualquer pedido que vá mudar código, configuração ou documentação do repositório, ou que descreva um bug, uma ideia ou uma tarefa futura. Decide se o trabalho vira issue no GitHub, branch nova ou continua na branch atual, e escreve as mensagens de commit no padrão Conventional Commits. Também roda com /gitroute seguido do pedido.
---

# gitroute

Antes de começar qualquer trabalho no repositório, decida **como esse trabalho entra no git**. Classifique o pedido em uma de três rotas, explique a decisão em uma linha e depois execute ou prepare os comandos. Durante o trabalho, escreva todos os commits no padrão Conventional Commits.

## Quando usar

- **Use** em qualquer pedido que vá mudar arquivos do repositório ("corrige o login", "adiciona dark mode") ou que registre algo para depois ("um dia quero ver isso de cache").
- **Use** quando o usuário digitar `/gitroute <pedido>`.
- **Não use** em perguntas que não mudam nada ("o que faz essa função?", "explica esse erro").
- **Não use** fora de um repositório git. Se `git rev-parse --is-inside-work-tree` falhar, avise em uma linha e siga sem a skill.

## Passo 1: ler o contexto (sempre, em silêncio)

```bash
git rev-parse --abbrev-ref HEAD                    # branch atual
git symbolic-ref --short refs/remotes/origin/HEAD  # branch base (fallback: main, depois master)
git status --porcelain                             # árvore limpa ou suja
git log --oneline -10                              # assunto da branch e estilo dos commits
git branch -a                                      # padrão de nomes já usado
ls commitlint.config.* .commitlintrc* 2>/dev/null  # regras de commit do projeto
```

Pare e avise, sem criar nada, se houver rebase, merge ou cherry-pick em andamento (`.git/rebase-merge`, `.git/rebase-apply`, `.git/MERGE_HEAD`).

## Passo 2: escolher a rota

### Regras de decisão (nesta ordem; vale a primeira que bater)

1. O pedido é vago, para depois, grande demais ou um bug sem reprodução → **ISSUE**
2. A branch atual é a base (`main` / `master`) → **BRANCH NOVA**
3. O pedido continua o assunto da branch atual (pelo nome da branch ou pelos últimos commits) → **BRANCH ATUAL**
4. Qualquer outro caso → **BRANCH NOVA**

Se ficar em dúvida entre duas rotas, escolha a mais segura (ISSUE > BRANCH NOVA > BRANCH ATUAL) e diga por quê.

### Rota ISSUE (registrar, não implementar agora)

**Sinais**
- Ideia vaga ou sem critério de pronto ("seria legal se...", "pensar em...", "um dia").
- Bug sem passos de reprodução, ou que não reproduz.
- Trabalho explicitamente para depois ("anota", "lembra disso", "depois a gente vê").
- Escopo grande demais para uma mudança focada (vários módulos, precisa de decisão de design).

**Ação**
1. Monte o comando:
   ```bash
   gh issue create \
     --title "<título curto no imperativo>" \
     --label "<labels>" \
     --body "<corpo>"
   ```
2. O **corpo** tem estas seções:
   ```markdown
   ## Contexto
   ## Problema / Ideia
   ## Passos para reproduzir   (só bug; se não houver: "não reproduzido ainda")
   ## Critério de pronto (proposto)
   ## Notas
   ```
3. **Labels**, mapeadas pelo tipo Conventional Commits do trabalho:

   | Tipo | Label |
   |---|---|
   | `feat`, `perf` | `enhancement` |
   | `fix` | `bug` |
   | `docs` | `documentation` |
   | `refactor`, `style` | `refactor` |
   | `build`, `ci`, `chore`, `test` | `chore` |

   Acrescente `needs-repro` (bug sem reprodução) e `needs-design` (ideia vaga ou grande) quando couber.
4. Confira as labels com `gh label list`. Se uma não existir, sugira `gh label create`, sem criar sozinho.
5. **Mostre o comando completo e peça confirmação** antes de rodar, porque a issue fica pública no GitHub.
6. **Não implemente nada** nesta rota.

### Rota BRANCH NOVA (implementar agora, isolado)

**Sinais**
- Mudança pequena, focada e com objetivo claro (cabe em uma frase).
- Dá para terminar em uma sessão.
- É sequencial: não depende de outra tarefa em andamento.
- É diferente do trabalho que já está na branch atual.

**Ação**
1. Se `git status --porcelain` mostrar mudanças, **pare e pergunte** o que fazer com elas: commitar, fazer stash ou levar para a nova branch.
2. Rode `git fetch origin <base>`. Se não houver remote, use a branch base local e avise.
3. Monte o nome: `<tipo>/<slug>`
   - `<tipo>` é um dos tipos Conventional Commits da tabela abaixo.
   - `<slug>` em kebab-case, sem acentos, com no máximo 5 palavras. O idioma segue o das branches existentes; se não houver nenhuma, use português.
   - Se o trabalho vier de uma issue, ponha o número no começo: `fix/123-login-duplicado`. Leia a issue antes com `gh issue view <N>`.
   - Se o nome já existir, pergunte se é para reusar a branch ou criar uma com sufixo.
4. Crie a branch: `git switch -c <tipo>/<slug> origin/<base>`. Faça isso sem perguntar se a árvore estiver limpa.
5. Siga com a implementação.

Se o HEAD estiver destacado (detached), pergunte a partir de onde a branch deve sair.

### Rota BRANCH ATUAL (continuar onde está)

**Sinais**
- O pedido continua o trabalho da branch atual, com o mesmo assunto do nome da branch ou dos últimos commits.
- É um ajuste trivial dentro da tarefa em andamento ("muda essa cor", "renomeia essa variável").

**Ação:** diga em uma linha que vai seguir na branch atual e comece. Esta rota nunca vale na branch base.

## Passo 3: commits no padrão Conventional Commits

Vale para as rotas BRANCH NOVA e BRANCH ATUAL.

### Formato

```
<tipo>(<escopo opcional>)<! opcional>: <descrição>

<corpo opcional: o quê e por quê, não o como>

<rodapé opcional: Closes #N / Refs #N / BREAKING CHANGE: ...>
```

### Tipos (os mesmos do prefixo da branch)

| Tipo | Quando usar | Versão (SemVer) |
|---|---|---|
| `feat` | nova funcionalidade para o usuário | MINOR |
| `fix` | correção de bug | PATCH |
| `docs` | só documentação | nenhum |
| `style` | formatação, sem mudar lógica | nenhum |
| `refactor` | muda o código sem mudar o comportamento | nenhum |
| `perf` | melhora de desempenho | PATCH |
| `test` | adiciona ou corrige testes | nenhum |
| `build` | build ou dependências (npm, vite) | nenhum |
| `ci` | pipelines de CI (GitHub Actions) | nenhum |
| `chore` | manutenção que não entra nas outras | nenhum |
| `revert` | desfaz um commit anterior | depende |

Qualquer tipo seguido de `!`, ou um rodapé `BREAKING CHANGE:`, indica uma mudança que quebra compatibilidade (MAJOR).

### Regras da mensagem

- Cabeçalho com no máximo 72 caracteres; descrição no imperativo, começando em minúscula e sem ponto final ("adiciona toggle de dark mode", não "Adicionado toggle.").
- **Escopo:** a área afetada, tirada da pasta ou do módulo (`auth`, `header`, `api`). Use os escopos que já aparecem em `git log --oneline -30`. Se não houver um claro, omita.
- **Idioma:** os tipos ficam sempre em inglês. A descrição segue o idioma do histórico do repositório; se o histórico estiver vazio, use português.
- **Um commit = uma mudança lógica.** Se o trabalho misturar tipos (ex.: um fix e um refactor), separe em commits diferentes, adicionando arquivo por arquivo ou com `git add -p`.
- **Ligação com a issue:** `Closes #N` fecha a issue no merge; `Refs #N` só referencia.
- **commitlint:** se o projeto tiver `commitlint.config.*`, `.commitlintrc*` ou `commitlint` no `package.json`, as regras de lá (tipos e escopos permitidos, tamanho máximo) têm prioridade sobre estas.

### Coerência entre branch e commits

- O prefixo da branch indica o tipo principal: `feat/dark-mode-toggle` → commits na maioria `feat(...)`.
- Se aparecer um trabalho grande de outro tipo (ex.: um `docs` inteiro dentro de uma `feat/`), avise que talvez ele mereça uma branch própria.
- **Título do PR**, se for sugerido: no mesmo formato do commit principal, para funcionar com squash merge.

### Quando commitar

- No fim de cada passo lógico do trabalho, mostre a mensagem completa e **peça confirmação** antes de rodar o `git commit`.
- Nunca rode `git commit --amend`, `git push` ou `git push --force` sem um pedido explícito.

## Formato de saída

No começo da resposta, sempre:

```
🧭 Rota: <ISSUE | BRANCH NOVA | BRANCH ATUAL>
Motivo: <1 frase>
Comando: <comando ou "nenhum">
Tipo CC: <feat | fix | ... | não se aplica>
```

Na rota ISSUE, pare aqui e espere a confirmação. Nas outras, siga com o trabalho.

No fim de cada passo do trabalho:

```
📝 Commit sugerido:
<tipo>(<escopo>): <descrição>

<corpo, se houver>

<rodapé, se houver>
```

## Erros comuns

- `gh` não instalado ou não autenticado (`gh auth status` falha): mostre o comando pronto e o link `https://github.com/<owner>/<repo>/issues/new`, sem tentar de novo.
- Repositório sem remote: use a branch local como base e avise.
- HEAD destacado: pergunte de onde sair.
- Rebase ou merge em andamento: pare e avise.

## Exemplos

| Pedido | Contexto | Resultado esperado |
|---|---|---|
| "um dia quero ver isso de cache no backend" | qualquer branch | ISSUE, labels `enhancement` e `needs-design` |
| "às vezes o login falha, não sei quando" | qualquer | ISSUE, labels `bug` e `needs-repro` |
| "corrige o botão de salvar que envia duas vezes ao apertar enter" | em `main` | BRANCH NOVA `fix/salvar-envio-duplo`; commit `fix(form): evita envio duplo ao apertar enter` |
| "adiciona toggle de dark mode no header" | em `main` | BRANCH NOVA `feat/dark-mode-toggle`; commit `feat(header): adiciona toggle de dark mode` |
| "muda a cor do toggle para azul" | em `feat/dark-mode-toggle` | BRANCH ATUAL; commit `feat(header): usa azul no toggle de dark mode` |
| "agora atualiza o README com o setup" | em `feat/dark-mode-toggle` | BRANCH NOVA `docs/readme-setup`; commit `docs(readme): adiciona passos de setup` |
| "implementa a issue #42 (filtro por data)" | em `main` | BRANCH NOVA `feat/42-filtro-por-data`; commit com rodapé `Closes #42` |
| "remove o endpoint /v1/users, agora só existe /v2" | em `main` | BRANCH NOVA `feat/remove-users-v1`; commit `feat(api)!: remove endpoint /v1/users` com rodapé `BREAKING CHANGE:` |
| "corrige o bug do login e já reorganiza o arquivo" | em `main` | BRANCH NOVA `fix/...`; 2 commits: `fix(auth): ...` e `refactor(auth): ...` |
| "atualiza o vite para a versão 6" | em `main` | BRANCH NOVA `build/vite-6`; commit `build(deps): atualiza vite para 6` |
| "corrige o typo no footer" | em `main`, árvore suja | BRANCH NOVA, mas pergunta antes o que fazer com as mudanças pendentes |
| "o que essa função faz?" | qualquer | a skill não dispara |
