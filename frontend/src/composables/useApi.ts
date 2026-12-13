/**
 * O QUE É: composable que padroniza uma chamada à API em três estados: `carregando`, `erro` e
 *   `dados`.
 * POR QUE EXISTE: [Spec 13 seção 8] toda tela tem os mesmos estados (carregando com skeleton,
 *   erro com "tentar de novo", sucesso). Sem isto, cada tela reescreve o mesmo try/catch.
 * QUEM USA: views de lista e detalhe.
 * CONCEITOS:
 *   - [Vue] Composable: função `useAlgo()` que cria estado reativo e devolve para quem chamou.
 *     Diferente de um store, cada chamada cria um estado NOVO (cada tela tem o seu).
 *   - [Vue] shallowRef: só a troca do objeto inteiro é reativa, não cada campo dentro dele.
 *     Uma resposta com 100 lançamentos × 25 campos viraria milhares de proxies reativos com
 *     `ref`; como a lista sempre é substituída inteira (nunca editada campo a campo), `shallowRef`
 *     dá o mesmo resultado na tela com muito menos trabalho.
 *   - Corrida: se `executar` for chamado de novo antes da resposta anterior chegar (filtro mudou),
 *     só a última resposta é aplicada.
 * VEJA TAMBÉM: composables/useFilters.ts, components/base/BaseDataTable.vue.
 */
import { ref, shallowRef, type Ref, type ShallowRef } from 'vue'

export interface EstadoApi<T, A extends unknown[]> {
  dados: ShallowRef<T | null>
  carregando: Ref<boolean>
  erro: Ref<string | null>
  executar: (...args: A) => Promise<T | null>
}

export function useApi<T, A extends unknown[] = []>(
  chamada: (...args: A) => Promise<T>,
  mensagemErro = 'Não foi possível carregar os dados.',
): EstadoApi<T, A> {
  // [Vue] shallowRef: ver comentário no topo do arquivo.
  const dados = shallowRef<T | null>(null)
  const carregando = ref(false)
  const erro = ref<string | null>(null)
  let ultimaChamada = 0

  async function executar(...args: A): Promise<T | null> {
    const numero = ++ultimaChamada
    carregando.value = true
    erro.value = null
    try {
      const resultado = await chamada(...args)
      if (numero === ultimaChamada) {
        dados.value = resultado
      }
      return resultado
    } catch {
      if (numero === ultimaChamada) {
        erro.value = mensagemErro
      }
      return null
    } finally {
      if (numero === ultimaChamada) {
        carregando.value = false
      }
    }
  }

  return { dados, carregando, erro, executar }
}
