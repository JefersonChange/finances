# Treinamento: criar um módulo no frontend

Senta aqui que eu te mostro o caminho com o módulo que já existe, o de itens (cartão de crédito, curso, carro...). Ele não vive sozinho: a lista de tipos entra no formulário de lançamento, o lançamento aponta para um item, e o detalhe do item mostra os lançamentos aprovados dele. Quando você for criar o próximo módulo, você repete esta mesma ordem de arquivos. Só troca o nome.

O mapa curto, para você não se perder no meio do caminho: a **view** decide o que a tela faz, o **componente** desenha, o **composable** guarda o estado daquela tela, a **store** guarda o que várias telas compartilham, e **`services/api`** é a única pasta que fala com o servidor. A regra escrita está em [ARQUITETURA.md](./ARQUITETURA.md) e na Spec 13.

Antes de criar qualquer arquivo, abra a spec do assunto (`docs/specs/02-itens.md` para este exemplo) e olhe um módulo pronto ao lado. O de itens é o molde de cadastro. O de lançamento é o molde de tela que junta vários módulos.

## 1. O tipo que espelha o que a API manda

Arquivo: `frontend/src/types/item.ts`.

Aqui mora o formato da resposta, o espelho do `ItemResource` do Laravel. Três tipos neste arquivo, e cada um tem um dono:

- `Item` é o cadastro (`id`, `nome`, `descricao`, `ativo`…).
- `FiltrosItens` é o que a lista aceita na query (`nome`, `ativo`, `page`).
- `EntradaLinhaDoTempo` é a relação com lançamento: um lançamento já aprovado deste item (`lancamento_id`, `descricao`, `tipo`, `valor`). O valor é o do lançamento inteiro: não há rateio ([ADR 12](../adr/0012-controle-financeiro-por-item.md)).

Dinheiro que veio da API fica como **texto** (`"1234.56"`). Centavos inteiros só existem dentro da tela, no `MoneyInput`, e a conversão passa por `frontend/src/utils/dinheiro.ts`.

Quando o seu módulo for novo, crie `frontend/src/types/<assunto>.ts` com o mesmo papel: um tipo para o resource, um para os filtros, e um para cada pedaço que outro módulo devolve junto (a linha do tempo é esse pedaço).

## 2. O schema do formulário, irmão do FormRequest

Arquivo: `frontend/src/schemas/item.ts`.

`schemaItem` é o Zod do formulário. Os nomes dos campos são os mesmos do `SalvarItemRequest` (`nome`, `descricao`, `ativo`). No fim do arquivo, `export type DadosItem = z.infer<typeof schemaItem>` vira o tipo do corpo que a função de criar e a de atualizar recebem.

O backend exporta as regras para `frontend/src/schemas/regras-backend.json`. O teste `frontend/src/schemas/__tests__/espelhoBackend.spec.ts` compara esse JSON com o Zod. Mudou o FormRequest? Rode `docker compose exec backend php artisan schemas:exportar` e ajuste o schema até esse teste passar.

O formulário de lançamento faz a mesma coisa em `frontend/src/schemas/lancamento.ts` (`schemaLancamento` e `paraApi`, que transforma centavos em texto decimal antes de sair).

## 3. As requisições, uma função por operação

Arquivo: `frontend/src/services/api/itens.ts`.

Este arquivo importa o Axios **só** através de `cliente`, que está em `frontend/src/services/api/cliente.ts`. O `cliente` já aponta para `/api/v1`, manda o cookie de sessão e o token CSRF. Você escreve a função e o caminho:

| Função | Método e caminho | O que devolve |
|---|---|---|
| `listarItens` | `GET /itens` | `Paginado<Item>` (a lista inteira, com `data` e `meta`) |
| `buscarItem` | `GET /itens/:id` | `data.data`, o `Item` |
| `criarItem` | `POST /itens` | `data.data` |
| `atualizarItem` | `PUT /itens/:id` | `data.data` |
| `excluirItem` | `DELETE /itens/:id` | nada |
| `buscarLinhaDoTempo` | `GET /itens/:id/linha-do-tempo` | `data.data`, a lista de `EntradaLinhaDoTempo` |

Lista paginada devolve o pacote inteiro. Um resource sozinho devolve `data.data`, porque o Laravel embrulha em `{ data: ... }`. O tipo `Paginado` e o tipo `RespostaResource` estão em `frontend/src/types/api.ts`.

O módulo de lançamento tem o par em `frontend/src/services/api/lancamentos.ts` (`criarLancamento`, `buscarLancamento`, `atualizarLancamento`, `aprovarLancamento`). O de tipos tem `frontend/src/services/api/tiposLancamento.ts`.

Nenhuma view, store ou componente importa `axios`. Se precisar saber o status de um erro, importe de `frontend/src/services/api/erros.ts`: `statusHttp`, `mensagemDoErro`, `aplicarErros422`.

## 4. Onde o estado mora

Aqui é o ponto em que a relação entre módulos se decide. Tem três lugares, e cada um existe por um motivo.

**Estado de uma tela, criado na hora.** `useApi` (`frontend/src/composables/useApi.ts`) devolve `dados`, `carregando`, `erro` e `executar`. Cada chamada cria um estado novo. A lista usa um. O detalhe usa dois, um para o cadastro e outro para a linha do tempo:

```ts
const item = useApi(buscarItem, 'Não foi possível carregar o item.')
const linhaDoTempo = useApi(buscarLinhaDoTempo, 'Não foi possível carregar a linha do tempo.')
```

Isso está em `frontend/src/views/itens/ItemDetalheView.vue`. A lista faz igual em `ItensView.vue`, passando `listarItens` para o `useApi`.

**Filtro e página na URL.** `useFilters` (`frontend/src/composables/useFilters.ts`) lê e grava a query. `usePagination` (`frontend/src/composables/usePagination.ts`) lê o `meta` que a API devolveu. A `ItensView` liga os três: quando o filtro ou a página mudam, o callback chama `executar` com `{ nome, ativo, page }`.

**Dado que várias telas leem, e que precisa recarregar depois de salvar.** Isso vira store. O exemplo do projeto é `useTiposStore` em `frontend/src/stores/tipos.ts`. Quem usa: `TiposView`, `LancamentoFormView` e `ItemLancamentosView`. `carregar()` só busca se ainda não carregou; `salvar` e `excluir` chamam `carregar(true)` para invalidar o cache.

Item **não** tem store. O formulário de lançamento busca só o item da rota, na hora, com `buscarItem(idItem.value)`; os relatórios pedem a lista com `listarItens({ per_page: 100 })` para o filtro. Se o dado é de uma abertura de tela, busque na view. Se o mesmo cadastro pequeno aparece em filtro, formulário e outra lista, e muda pouco, aí sim copie o `useTiposStore`.

Mais duas stores que toda tela pode usar, sem criar uma nova:

- `useAuthStore` (`frontend/src/stores/auth.ts`) responde `temPapel('admin')` ou `temPapel('admin', 'revisor')`. O botão "Novo item" só aparece para admin por causa disso. Quem protege de verdade é o backend, com 403.
- `useNotificacoesStore` (`frontend/src/stores/notificacoes.ts`) mostra o toast. `sucesso` depois de salvar, `erro` quando a falha não é de campo.

## 5. Componentes: quem desenha e quem busca

Peça reutilizável, sem saber de item nem de lançamento, fica em `frontend/src/components/base/`. `BaseInput`, `BaseSelect`, `BaseDataTable`, `BaseButton`, `MoneyInput`, `BaseSkeleton`. Eles recebem props, `v-model` e slots. O lint impede que um arquivo dessa pasta importe store, service ou Axios.

Peça de um assunto fica em `frontend/src/components/<assunto>/`. O `ModalAjuste` (`frontend/src/components/lancamentos/ModalAjuste.vue`) é o caso da relação: ele recebe o `lancamento` por prop e emite `confirmar` com o valor final e a descrição. Quem chama a API (`ajustarLancamento`) é a view `ItemLancamentosView`. O modal só desenha e valida.

Se o seu módulo precisar de um editor, um badge ou um modal que só ele entende, crie `frontend/src/components/<assunto>/Nome.vue` e passe os dados da relação por prop. A busca fica na view.

## 6. As telas, na ordem em que a pessoa clica

Tudo isso vive em `frontend/src/views/itens/`.

**Lista — `ItensView.vue`, rota `itens`, URL `/itens`.**

O menu em `frontend/src/layouts/AppLayout.vue` tem o item `{ rotulo: 'Itens', destino: { name: 'itens' } }`. A view monta `useApi` + `useFilters` + `usePagination`, desenha os filtros com `BaseInput` e `BaseSelect`, e a tabela com `BaseDataTable`. O link "Novo item" aponta para `{ name: 'item-novo' }` e só renderiza se `auth.temPapel('admin')`. Cada linha tem "Custos" e "Retornos" (`rotaLista`) para qualquer papel, e "Adicionar custo" e "Adicionar retorno" para admin e revisor.

**Formulário — `ItemFormView.vue`, rotas `item-novo` e `item-editar`.**

`useForm` da VeeValidate recebe `toTypedSchema(schemaItem)`. Cada campo sai de `defineField`. No `onMounted`, se a rota trouxe `id`, chama `buscarItem` e `resetForm`. O salvar é o `handleSubmit`: sem `id` chama `criarItem`, com `id` chama `atualizarItem`. Os dois recebem `DadosItem`, o tipo inferido do Zod. Abaixo do nome fica a dica "Evite dados pessoais no nome" (Spec 02 RN-07).

Na volta:

1. `liberar()`, do `useUnsavedChanges` (`frontend/src/composables/useUnsavedChanges.ts`), para a troca de rota não perguntar "descartar alterações?".
2. `notificacoes.sucesso(...)`.
3. `router.push({ name: 'item-detalhe', params: { id: salvo.id } })`.

Se o backend recusar com 422, `aplicarErros422(setErrors, erro)` coloca a mensagem no campo. O utilitário converte o caminho do Laravel (`itens.0.valor_total`) para o caminho do VeeValidate (`itens[0].valor_total`). Outro erro vira `notificacoes.erro(mensagemDoErro(...))`.

**Detalhe — `ItemDetalheView.vue`, rota `item-detalhe`, URL `/itens/:id`.**

Dois `useApi` no `onMounted`: `item.executar(Number(props.id))` e `linhaDoTempo.executar(Number(props.id), {})`. A linha do tempo é a relação aparecendo na tela: valores que a API já mandou (`valor`), formatados com `formatarMoeda` de `frontend/src/utils/formatar.ts`. Daqui saem os atalhos para custos e retornos.

**Lista da relação — `ItemLancamentosView.vue`, rotas `item-custos` e `item-retornos`.**

A mesma view serve custo e retorno. A rota manda `direcao` no `meta` (`'CUSTO'` ou `'RETORNO'`). Ela usa `useTiposStore` para o filtro de tipo e a API de lançamentos para as linhas. Os nomes das rotas não ficam espalhados: `frontend/src/utils/rotasItemLancamento.ts` tem `rotaLista`, `rotaNovo`, `rotaEditar` e os rótulos.

**Formulário da relação — `LancamentoFormView.vue`, rotas `item-custo-novo`, `item-custo-editar`, `item-retorno-novo`, `item-retorno-editar`.**

Esta é a tela que junta os três módulos. No `onMounted` ela dispara as duas buscas juntas:

```ts
const [, item] = await Promise.all([tiposStore.carregar(), buscarItem(idItem.value)])
```

`tiposStore.carregar()` vem da store de tipos. `buscarItem` vem do service de itens: o nome aparece no cabeçalho, somente leitura, e o `item_id` vai no corpo do lançamento (Invariante I3). Se o item estiver inativo, a tela avisa antes de a pessoa preencher (Spec 04 RN-08). O lançamento em edição, se houver `id`, vem depois, com `buscarLancamento` do service de lançamentos. O select de tipo lê `tiposStore.tipos` filtrado pela `direcao` da rota.

Salvar lançamento continua no service de lançamentos (`criarLancamento` / `atualizarLancamento`). Aprovar é outra chamada (`aprovarLancamento`), disparada pelo clique da pessoa. O front não marca lançamento como aprovado sozinho. O comprovante é opcional: sem arquivo, o lançamento aparece em `AvisosView` (`/avisos`), que chama `listarLancamentos({ sem_comprovante: true })`.

**Avisos — `AvisosView.vue`, rota `avisos`, URL `/avisos`.**

Lista custos e retornos sem comprovante. Cada linha mostra uma exclamação e a frase "Este lançamento não tem comprovante." Admin e revisor seguem para o formulário (`rotaEditar`) para anexar, mesmo se o lançamento já não for rascunho. Consulta vai para a lista do item. O menu está em `AppLayout.vue`.

## 7. Registrar a rota e o menu

Arquivo: `frontend/src/router/index.ts`, dentro dos `children` do `AppLayout`.

Cada rota carrega a view com `() => import('@/views/...')`, para o código só baixar quando a pessoa abre a tela. O que você preenche:

- `name`, estável, usado no `RouterLink` (`'itens'`, `'item-novo'`, `'item-detalhe'`).
- `meta.titulo`, que o `afterEach` coloca na aba (`Itens · Finances`).
- `meta.papeis`, quando a tela não é para todo mundo (`['admin']` no cadastro de item, `['admin', 'revisor']` no lançamento). O guard `verificarAcesso`, no mesmo arquivo, manda para `sem-permissao` se o papel não bater, e para `login` com `?redirect=` se a sessão não existir.
- `props: true` quando o parâmetro da URL (`:id`) deve chegar como prop da view. No lançamento o `props` é uma função, porque a mesma view recebe `itemId`, `direcao` e, na edição, `id`.

A rota mais específica vem antes da mais genérica. `/itens/novo` está acima de `/itens/:id`, senão `novo` seria lido como id.

Se a lista deve lembrar filtro e rolagem ao voltar do detalhe, acrescente duas coisas em `frontend/src/layouts/AppLayout.vue`:

- o nome do arquivo da view em `listasEmCache` (`'ItensView'`), que é o que o `KeepAlive` guarda;
- o `name` da rota em `rotasDeLista` (`'itens'`).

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
8. Se outra tela precisar de um pedaço deste módulo, a view dessa outra tela importa a função do service (ou a store) e entrega o resultado por prop. O componente filho não busca sozinho. O molde é a `ItemLancamentosView` chamando a API de ajuste, e o `ModalAjuste` só recebendo o lançamento por prop.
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
