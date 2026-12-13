/**
 * O QUE É: estado de paginação de uma lista vinda da API Laravel (`meta`).
 * POR QUE EXISTE: os controles "Anterior / Próxima" e o texto "1–15 de 42" são iguais em todas as
 *   listas.
 * QUEM USA: views de lista (com o componente PaginacaoLista).
 * CONCEITOS: [Vue] computed derivados da `meta` da resposta.
 */
import { computed, type Ref } from 'vue'
import type { MetaPaginacao } from '@/types/api'

export function usePagination(meta: Ref<MetaPaginacao | null | undefined>) {
  const paginaAtual = computed(() => meta.value?.current_page ?? 1)
  const ultimaPagina = computed(() => meta.value?.last_page ?? 1)
  const temAnterior = computed(() => paginaAtual.value > 1)
  const temProxima = computed(() => paginaAtual.value < ultimaPagina.value)
  const resumo = computed(() => {
    const m = meta.value
    if (!m || m.total === 0) {
      return 'Nenhum registro'
    }
    return `${m.from ?? 0}–${m.to ?? 0} de ${m.total}`
  })

  return { paginaAtual, ultimaPagina, temAnterior, temProxima, resumo }
}
