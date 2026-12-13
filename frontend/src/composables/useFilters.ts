/**
 * O QUE É: filtros de uma lista sincronizados com a query string da URL.
 * POR QUE EXISTE: [Spec 02/04 seção 8] filtros na URL permitem recarregar a página, voltar com o
 *   botão do navegador e mandar o link filtrado para outra pessoa, sem perder nada.
 * QUEM USA: ItensView, ItemLancamentosView, DocumentosFilaView, RelatoriosView.
 * CONCEITOS:
 *   - [Vue] reactive: objeto reativo com todos os filtros; `filtros.nome = 'Ana'` já atualiza a tela.
 *   - [Vue] watch (deep): quando qualquer filtro muda, grava na URL e chama `aoMudar` (recarregar).
 *     Mudar um filtro volta para a página 1 (senão a pessoa fica na página 5 de uma lista de 2).
 *     Há uma espera curta (atrasoMs) para não chamar a API a cada tecla digitada.
 *   - Valores vazios ('' ou undefined) saem da URL, para o link ficar limpo.
 *   - `router.replace` (e não push): mudar filtro não cria uma entrada nova no histórico a cada
 *     tecla digitada.
 * VEJA TAMBÉM: composables/__tests__/useFilters.spec.ts.
 */
import { onActivated, reactive, ref, watch, type UnwrapRef } from 'vue'
import { useRoute, useRouter, type LocationQuery } from 'vue-router'

type ValorFiltro = string | number | undefined
type Filtros = Record<string, ValorFiltro>

/**
 * Lê a query da URL. A URL só tem texto: os campos listados em `numeros` (ex.: tipo_id) voltam a
 * ser number. Sem isso, `tipo_id` viria como "3" e o <select> (que compara 3 === "3") não
 * mostraria a opção escolhida depois de recarregar a página.
 */
function lerQuery<F extends Filtros>(
  query: LocationQuery,
  padroes: F,
  numeros: readonly (keyof F)[],
): F {
  const resultado = { ...padroes }
  for (const chave of Object.keys(padroes) as (keyof F & string)[]) {
    const bruto = query[chave]
    const texto = Array.isArray(bruto) ? bruto[0] : bruto
    if (typeof texto === 'string' && texto !== '') {
      const numero = Number(texto)
      const ehNumero = numeros.includes(chave) || typeof padroes[chave] === 'number'
      if (!ehNumero) {
        resultado[chave] = texto as F[typeof chave]
      } else if (Number.isFinite(numero)) {
        resultado[chave] = numero as F[typeof chave]
      }
    }
  }
  return resultado
}

export interface OpcoesFiltros<F> {
  /** Espera depois da última mudança antes de recarregar (digitação). Padrão: 300 ms. */
  atrasoMs?: number
  /** Campos numéricos (ids) cujo padrão é `undefined`. */
  numeros?: readonly (keyof F)[]
}

function paraQuery(filtros: Filtros): Record<string, string> {
  const query: Record<string, string> = {}
  for (const [chave, valor] of Object.entries(filtros)) {
    if (valor !== undefined && valor !== '') {
      query[chave] = String(valor)
    }
  }
  return query
}

/**
 * @param padroes valores iniciais (e tipos) dos filtros. Use `undefined` para "sem filtro".
 * @param aoMudar chamado com os filtros e a página sempre que mudam (inclusive na primeira vez).
 * @param opcoes atraso da digitação e campos numéricos (ver OpcoesFiltros).
 */
export function useFilters<F extends Filtros>(
  padroes: F,
  aoMudar: (filtros: F, pagina: number) => void,
  { atrasoMs = 300, numeros = [] }: OpcoesFiltros<F> = {},
) {
  const route = useRoute()
  const router = useRouter()

  // [Vue] reactive: um objeto com todos os filtros.
  const filtros = reactive(lerQuery(route.query, padroes, numeros)) as UnwrapRef<F> & F
  const paginaNaUrl = Number(route.query.page)
  const pagina = ref(Number.isInteger(paginaNaUrl) && paginaNaUrl > 1 ? paginaNaUrl : 1)

  function sincronizar(): void {
    const query = paraQuery(filtros)
    if (pagina.value > 1) {
      query.page = String(pagina.value)
    }
    void router.replace({ query })
    aoMudar({ ...filtros }, pagina.value)
  }

  let temporizador: ReturnType<typeof setTimeout> | undefined

  // [Vue] watch com deep: observa todos os campos do objeto de filtros.
  watch(
    filtros,
    () => {
      clearTimeout(temporizador)
      temporizador = setTimeout(() => {
        // Filtro novo volta para a página 1; o watch da página faz a sincronização.
        if (pagina.value !== 1) {
          pagina.value = 1
        } else {
          sincronizar()
        }
      }, atrasoMs)
    },
    { deep: true },
  )
  watch(pagina, sincronizar)

  /** Volta tudo ao padrão. */
  function limpar(): void {
    Object.assign(filtros, padroes)
  }

  // [Vue] onActivated: a lista fica guardada no KeepAlive. Ao voltar do detalhe ou do formulário,
  // a URL volta a mostrar os filtros e os dados são recarregados (podem ter mudado).
  // A primeira ativação acontece junto com a montagem; essa é ignorada (a carga já foi feita).
  let primeiraAtivacao = true
  onActivated(() => {
    if (!primeiraAtivacao) {
      sincronizar()
    }
    primeiraAtivacao = false
  })

  // Primeira carga com o que veio na URL.
  aoMudar({ ...filtros }, pagina.value)

  return { filtros, pagina, limpar }
}
