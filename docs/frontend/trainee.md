# Treinamento: criar um módulo no frontend

> **Aviso (2026-12-13):** o produto passou a ser um controle financeiro **por item**, sem rateio ([ADR 12](../adr/0012-controle-financeiro-por-item.md)). Este guia descreve o código **atual**, que ainda usa funcionários e rateio até a fase **FI** (PROMPT seção 14). A FI atualiza este arquivo junto com o código.

Senta aqui que eu te mostro o caminho com o módulo que já existe, o de funcionários. Ele não vive sozinho: a lista de tipos entra no formulário de lançamento, o lançamento aponta para um funcionário, e o detalhe do funcionário mostra a parte dele nos lançamentos. Quando você for criar o próximo módulo, você repete esta mesma ordem de arquivos. Só troca o nome.

O mapa curto, para você não se perder no meio do caminho: a **view** decide o que a tela faz, o **componente** desenha, o **composable** guarda o estado daquela tela, a **store** guarda o que várias telas compartilham, e **`services/api`** é a única pasta que fala com o servidor. A regra escrita está em [ARQUITETURA.md](./ARQUITETURA.md) e na Spec 13.

Antes de criar qualquer arquivo, abra a spec do assunto (`docs/specs/02-funcionarios.md` para este exemplo) e olhe um módulo pronto ao lado. O de funcionários é o molde de cadastro. O de lançamento é o molde de tela que junta vários módulos.

## 1. O tipo que espelha o que a API manda

Arquivo: `frontend/src/types/funcionario.ts`.

Aqui mora o formato da resposta, o espelho do `FuncionarioResource` do Laravel. Três tipos neste arquivo, e cada um tem um dono:

- `Funcionario` é o cadastro (`id`, `nome`, `cpf`, `cargo`, `ativo`, `admitido_em`…).
- `FiltrosFuncionarios` é o que a lista aceita na query (`nome`, `cargo`, `ativo`, `page`).
- `ItemLinhaDoTempo` é a relação com lançamento: uma linha da parte deste funcionário num lançamento já aprovado (`lancamento_id`, `valor`, `percentual`, `valor_parte`).

Dinheiro que veio da API fica como **texto** (`"1234.56"`). Centavos inteiros só existem dentro da tela, no `MoneyInput`, e a conversão passa por `frontend/src/utils/dinheiro.ts`.

Quando o seu módulo for novo, crie `frontend/src/types/<assunto>.ts` com o mesmo papel: um tipo para o resource, um para os filtros, e um para cada pedaço que outro módulo devolve junto (a linha do tempo é esse pedaço).

## 2. O schema do formulário, irmão do FormRequest

Arquivo: `frontend/src/schemas/funcionario.ts`.

`schemaFuncionario` é o Zod do formulário. Os nomes dos campos são os mesmos do `SalvarFuncionarioRequest` (`nome`, `cpf`, `cargo`, `centro_custo`, `admitido_em`, `desligado_em`, `ativo`). No fim do arquivo, `export type DadosFuncionario = z.infer<typeof schemaFuncionario>` vira o tipo do corpo que a função de criar e a de atualizar recebem.

O backend exporta as regras para `frontend/src/schemas/regras-backend.json`. O teste `frontend/src/schemas/__tests__/espelhoBackend.spec.ts` compara esse JSON com o Zod. Mudou o FormRequest? Rode `docker compose exec backend php artisan schemas:exportar` e ajuste o schema até esse teste passar.

O formulário de lançamento faz a mesma coisa em `frontend/src/schemas/lancamento.ts` (`schemaLancamento` e `paraApi`, que transforma centavos em texto decimal antes de sair).

## 3. As requisições, uma função por operação

Arquivo: `frontend/src/services/api/funcionarios.ts`.

Este arquivo importa o Axios **só** através de `cliente`, que está em `frontend/src/services/api/cliente.ts`. O `cliente` já aponta para `/api/v1`, manda o cookie de sessão e o token CSRF. Você escreve a função e o caminho:

| Função | Método e caminho | O que devolve |
|---|---|---|
| `listarFuncionarios` | `GET /funcionarios` | `Paginado<Funcionario>` (a lista inteira, com `data` e `meta`) |
| `buscarFuncionario` | `GET /funcionarios/:id` | `data.data`, o `Funcionario` |
| `criarFuncionario` | `POST /funcionarios` | `data.data` |
| `atualizarFuncionario` | `PUT /funcionarios/:id` | `data.data` |
| `excluirFuncionario` | `DELETE /funcionarios/:id` | nada |
| `buscarLinhaDoTempo` | `GET /funcionarios/:id/linha-do-tempo` | `data.data`, a lista de `ItemLinhaDoTempo` |

Lista paginada devolve o pacote inteiro. Um resource sozinho devolve `data.data`, porque o Laravel embrulha em `{ data: ... }`. O tipo `Paginado` e o tipo `RespostaResource` estão em `frontend/src/types/api.ts`.

O módulo de lançamento tem o par em `frontend/src/services/api/lancamentos.ts` (`criarLancamento`, `buscarLancamento`, `atualizarLancamento`, `aprovarLancamento`). O de tipos tem `frontend/src/services/api/tiposLancamento.ts`.

Nenhuma view, store ou componente importa `axios`. Se precisar saber o status de um erro, importe de `frontend/src/services/api/erros.ts`: `statusHttp`, `mensagemDoErro`, `aplicarErros422`.

## 4. Onde o estado mora

Aqui é o ponto em que a relação entre módulos se decide. Tem três lugares, e cada um existe por um motivo.

**Estado de uma tela, criado na hora.** `useApi` (`frontend/src/composables/useApi.ts`) devolve `dados`, `carregando`, `erro` e `executar`. Cada chamada cria um estado novo. A lista usa um. O detalhe usa dois, um para o cadastro e outro para a linha do tempo:

```ts
const funcionario = useApi(buscarFuncionario, 'Não foi possível carregar o funcionário.')
const linhaDoTempo = useApi(buscarLinhaDoTempo, 'Não foi possível carregar a linha do tempo.')
```

Isso está em `frontend/src/views/funcionarios/FuncionarioDetalheView.vue`. A lista faz igual em `FuncionariosView.vue`, passando `listarFuncionarios` para o `useApi`.

**Filtro e página na URL.** `useFilters` (`frontend/src/composables/useFilters.ts`) lê e grava a query. `usePagination` (`frontend/src/composables/usePagination.ts`) lê o `meta` que a API devolveu. A `FuncionariosView` liga os três: quando o filtro ou a página mudam, o callback chama `executar` com `{ nome, cargo, ativo, page }`.

**Dado que várias telas leem, e que precisa recarregar depois de salvar.** Isso vira store. O exemplo do projeto é `useTiposStore` em `frontend/src/stores/tipos.ts`. Quem usa: `TiposView`, `LancamentoFormView` e `FuncionarioLancamentosView`. `carregar()` só busca se ainda não carregou; `salvar` e `excluir` chamam `carregar(true)` para invalidar o cache.

Funcionário **não** tem store. O formulário de lançamento pede a lista na hora, com `listarFuncionarios({ ativo: '1', per_page: 100 })`, e entrega o resultado para o componente por prop. Se o dado é de uma abertura de tela, busque na view. Se o mesmo cadastro pequeno aparece em filtro, formulário e outra lista, e muda pouco, aí sim copie o `useTiposStore`.

Mais duas stores que toda tela pode usar, sem criar uma nova:

- `useAuthStore` (`frontend/src/stores/auth.ts`) responde `temPapel('admin')` ou `temPapel('admin', 'revisor')`. O botão "Novo funcionário" só aparece para admin por causa disso. Quem protege de verdade é o backend, com 403.
- `useNotificacoesStore` (`frontend/src/stores/notificacoes.ts`) mostra o toast. `sucesso` depois de salvar, `erro` quando a falha não é de campo.

## 5. Componentes: quem desenha e quem busca

Peça reutilizável, sem saber de funcionário nem de lançamento, fica em `frontend/src/components/base/`. `BaseInput`, `BaseSelect`, `BaseDataTable`, `BaseButton`, `MoneyInput`, `BaseSkeleton`. Eles recebem props, `v-model` e slots. O lint impede que um arquivo dessa pasta importe store, service ou Axios.

Peça de um assunto fica em `frontend/src/components/<assunto>/`. O `RateioEditor` (`frontend/src/components/lancamentos/RateioEditor.vue`) é o caso da relação: ele recebe `funcionarios: { id, nome }[]` por prop e desenha as linhas "funcionário + percentual". Quem busca a lista é a view. O editor soma o percentual em centésimos inteiros e avisa se a soma não fecha 100.

Se o seu módulo precisar de um editor, um badge ou um modal que só ele entende, crie `frontend/src/components/<assunto>/Nome.vue` e passe os dados da relação por prop. A busca fica na view.

## 6. As telas, na ordem em que a pessoa clica

Tudo isso vive em `frontend/src/views/funcionarios/`.

**Lista — `FuncionariosView.vue`, rota `funcionarios`, URL `/funcionarios`.**

O menu em `frontend/src/layouts/AppLayout.vue` tem o item `{ rotulo: 'Funcionários', destino: { name: 'funcionarios' } }`. A view monta `useApi` + `useFilters` + `usePagination`, desenha os filtros com `BaseInput` e `BaseSelect`, e a tabela com `BaseDataTable`. O link "Novo funcionário" aponta para `{ name: 'funcionario-novo' }` e só renderiza se `auth.temPapel('admin')`.

**Formulário — `FuncionarioFormView.vue`, rotas `funcionario-novo` e `funcionario-editar`.**

`useForm` da VeeValidate recebe `toTypedSchema(schemaFuncionario)`. Cada campo sai de `defineField`. No `onMounted`, se a rota trouxe `id`, chama `buscarFuncionario` e `resetForm`. O salvar é o `handleSubmit`: sem `id` chama `criarFuncionario`, com `id` chama `atualizarFuncionario`. Os dois recebem `DadosFuncionario`, o tipo inferido do Zod.

Na volta:

1. `liberar()`, do `useUnsavedChanges` (`frontend/src/composables/useUnsavedChanges.ts`), para a troca de rota não perguntar "descartar alterações?".
2. `notificacoes.sucesso(...)`.
3. `router.push({ name: 'funcionario-detalhe', params: { id: salvo.id } })`.

Se o backend recusar com 422, `aplicarErros422(setErrors, erro)` coloca a mensagem no campo. O utilitário converte o caminho do Laravel (`rateios.0.percentual`) para o caminho do VeeValidate (`rateios[0].percentual`). Outro erro vira `notificacoes.erro(mensagemDoErro(...))`.

**Detalhe — `FuncionarioDetalheView.vue`, rota `funcionario-detalhe`, URL `/funcionarios/:id`.**

Dois `useApi` no `onMounted`: `funcionario.executar(Number(props.id))` e `linhaDoTempo.executar(Number(props.id), {})`. A linha do tempo é a relação aparecendo na tela: valores que a API já calculou (`valor_parte`), formatados com `formatarMoeda` de `frontend/src/utils/formatar.ts`. Daqui saem os atalhos para custos e retornos.

**Lista da relação — `FuncionarioLancamentosView.vue`, rotas `funcionario-custos` e `funcionario-retornos`.**

A mesma view serve custo e retorno. A rota manda `direcao` no `meta` (`'CUSTO'` ou `'RETORNO'`). Ela usa `useTiposStore` para o filtro de tipo e a API de lançamentos para as linhas. Os nomes das rotas não ficam espalhados: `frontend/src/utils/rotasFuncionarioLancamento.ts` tem `rotaLista`, `rotaNovo`, `rotaEditar` e os rótulos.

**Formulário da relação — `LancamentoFormView.vue`, rotas `funcionario-custo-novo`, `funcionario-custo-editar`, `funcionario-retorno-novo`, `funcionario-retorno-editar`.**

Esta é a tela que junta os três módulos. No `onMounted` ela dispara as três buscas juntas:

```ts
const [, lista, cadastro] = await Promise.all([
  tiposStore.carregar(),
  listarFuncionarios({ ativo: '1', per_page: 100 }),
  buscarFuncionario(idFuncionario.value),
])
```

`tiposStore.carregar()` vem da store de tipos. `listarFuncionarios` e `buscarFuncionario` vêm do service de funcionários. O lançamento em edição, se houver `id`, vem depois, com `buscarLancamento` do service de lançamentos. A lista de funcionários vira prop do `RateioEditor`. O select de tipo lê `tiposStore.tipos` filtrado pela `direcao` da rota.

Salvar lançamento continua no service de lançamentos (`criarLancamento` / `atualizarLancamento`). Aprovar é outra chamada (`aprovarLancamento`), disparada pelo clique da pessoa. O front não marca lançamento como aprovado sozinho.

## 7. Registrar a rota e o menu

Arquivo: `frontend/src/router/index.ts`, dentro dos `children` do `AppLayout`.

Cada rota carrega a view com `() => import('@/views/...')`, para o código só baixar quando a pessoa abre a tela. O que você preenche:

- `name`, estável, usado no `RouterLink` (`'funcionarios'`, `'funcionario-novo'`, `'funcionario-detalhe'`).
- `meta.titulo`, que o `afterEach` coloca na aba (`Funcionários · Finances`).
- `meta.papeis`, quando a tela não é para todo mundo (`['admin']` no cadastro de funcionário, `['admin', 'revisor']` no lançamento). O guard `verificarAcesso`, no mesmo arquivo, manda para `sem-permissao` se o papel não bater, e para `login` com `?redirect=` se a sessão não existir.
- `props: true` quando o parâmetro da URL (`:id`) deve chegar como prop da view. No lançamento o `props` é uma função, porque a mesma view recebe `funcionarioId`, `direcao` e, na edição, `id`.

A rota mais específica vem antes da mais genérica. `/funcionarios/novo` está acima de `/funcionarios/:id`, senão `novo` seria lido como id.

Se a lista deve lembrar filtro e rolagem ao voltar do detalhe, acrescente duas coisas em `frontend/src/layouts/AppLayout.vue`:

- o nome do arquivo da view em `listasEmCache` (`'FuncionariosView'`), que é o que o `KeepAlive` guarda;
- o `name` da rota em `rotasDeLista` (`'funcionarios'`).

E o item em `itensMenu`, com `rotulo` e `destino: { name: '...' }`. `papeis` no item esconde o link; a rota continua protegida pelo guard.

## 8. A ordem para o módulo novo

Quando o assunto for seu, faça nesta ordem. Troque `<assunto>` pelo nome em português sem acento (`fornecedor`, `centroCusto`, o que a spec disser).

1. Leia a spec em `docs/specs/` e o resource / FormRequest correspondentes no backend.
2. Crie `frontend/src/types/<assunto>.ts` com o tipo do resource e o dos filtros.
3. Crie `frontend/src/schemas/<assunto>.ts` com o Zod e o `type` inferido. Rode `schemas:exportar` e deixe o `espelhoBackend.spec.ts` verde.
4. Crie `frontend/src/services/api/<assunto>.ts` com uma função por operação, usando `cliente`. Liste, busque, crie, atualize. O corpo do criar/atualizar é o tipo do schema.
5. Decida o estado. Tela única: `useApi` dentro da view. Cadastro lido por várias telas: store em `frontend/src/stores/<assunto>.ts`, no formato do `useTiposStore` (`carregar`, `salvar`, `excluir`).
6. Crie a view de lista em `frontend/src/views/<assunto>/`. Ligue `useApi`, `useFilters` e `usePagination`. Desenhe com `BaseDataTable`.
7. Crie a view de formulário. `useForm` + `toTypedSchema` + `useUnsavedChanges`. Salvar chama a função do service, `liberar()`, toast, `router.push` para o detalhe. 422 passa por `aplicarErros422`.
8. Se outra tela precisar de um pedaço deste módulo, a view dessa outra tela importa a função do service (ou a store) e entrega o resultado por prop. O componente filho não busca sozinho. O molde é o `LancamentoFormView` carregando funcionários e tipos, e o `RateioEditor` só recebendo a lista.
9. Registre as rotas em `frontend/src/router/index.ts` (lazy, `name`, `meta.titulo`, `meta.papeis`, `props`). Coloque o link em `itensMenu`. Se for lista, entre em `listasEmCache` e `rotasDeLista`.
10. Cabeçalho no topo de cada arquivo novo: O QUE É, POR QUE EXISTE, QUEM USA, CONCEITOS, VEJA TAMBÉM. A primeira vez que um recurso do Vue aparecer naquele arquivo, marque `[Vue]`.

Dinheiro continua texto na API e centavos na tela. Data de competência continua string `AAAA-MM-DD`, formatada por `frontend/src/utils/formatar.ts`, sem `new Date()` em cima de um `DATE`.

## 9. O que conferir antes de dizer que terminou

Na pasta `frontend`:

```bash
npm run lint
npx vue-tsc --build
npm run test
```

O teste de arquitetura (`frontend/src/__tests__/regrasDeArquitetura.spec.ts`) já existe: ele quebra se um componente de `base/` importar store ou service, ou se alguém importar o Axios fora de `services/api`. O teste do espelho quebra se o Zod e o FormRequest divergirem.

Se a tela nova for a de revisão de documento, rode também `npx playwright test`. Nas outras, o Vitest do que você criou (componente, composable ou schema) basta.
