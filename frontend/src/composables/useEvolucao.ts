/**
 * O QUE É: carrega a evolução mensal de um item e recarrega quando o item ou o
 *   período mudam.
 * POR QUE EXISTE: [Spec 10 RN-08] o mesmo painel aparece no Dashboard e na ficha do item.
 *   A camada fica `componente → composable → service` (Spec 13 RN-02).
 * QUEM USA: components/relatorios/PainelEvolucao.vue.
 * CONCEITOS:
 *   - [Vue] watch com `immediate: true`: busca na montagem e de novo a cada mudança.
 *   - [Vue] toValue: aceita ref, getter ou valor puro (MaybeRefOrGetter).
 */
import { toValue, watch, type MaybeRefOrGetter } from 'vue'
import { useApi } from '@/composables/useApi'
import { buscarEvolucao } from '@/services/api/relatorios'

export function useEvolucao(
  itemId: MaybeRefOrGetter<number | null>,
  de: MaybeRefOrGetter<string>,
  ate: MaybeRefOrGetter<string>,
) {
  const estado = useApi(buscarEvolucao, 'Não foi possível carregar a evolução.')

  watch(
    () => [toValue(itemId), toValue(de), toValue(ate)] as const,
    ([id, inicio, fim]) => {
      if (id !== null) void estado.executar(id, { de: inicio, ate: fim })
    },
    { immediate: true },
  )

  return estado
}
