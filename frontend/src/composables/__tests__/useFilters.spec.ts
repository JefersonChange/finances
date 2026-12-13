/**
 * PROVA: [Spec 13 seção 11] useFilters lê os filtros da URL (com o tipo certo), grava na URL o que
 *   mudou (sem valores vazios) e volta para a página 1 quando um filtro muda.
 */
import { describe, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { useFilters } from '../useFilters'

async function montarCom(urlInicial: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/lista', component: { render: () => null } }],
  })
  await router.push(urlInicial)
  const aoMudar = vi.fn<(filtros: object, pagina: number) => void>()
  let api!: ReturnType<typeof useFilters<{ nome: string | undefined; tipo_id: number | undefined }>>
  const Teste = defineComponent({
    setup() {
      api = useFilters(
        { nome: undefined, tipo_id: undefined } as {
          nome: string | undefined
          tipo_id: number | undefined
        },
        aoMudar,
        { atrasoMs: 0, numeros: ['tipo_id'] },
      )
      return () => h('div')
    },
  })
  mount(Teste, { global: { plugins: [router] } })
  return { router, aoMudar, api }
}

describe('useFilters', () => {
  it('lê a URL respeitando o tipo (number continua number)', async () => {
    const { aoMudar, api } = await montarCom('/lista?nome=Ana&tipo_id=3&page=2')
    expect(api.filtros.nome).toBe('Ana')
    expect(api.filtros.tipo_id).toBe(3)
    expect(api.pagina.value).toBe(2)
    expect(aoMudar).toHaveBeenCalledWith({ nome: 'Ana', tipo_id: 3 }, 2)
  })

  it('mudar filtro grava na URL e volta para a página 1', async () => {
    const { router, aoMudar, api } = await montarCom('/lista?page=3')
    api.filtros.nome = 'Bruno'
    await new Promise((r) => setTimeout(r, 5))
    await nextTick()
    await flushPromises()
    expect(api.pagina.value).toBe(1)
    expect(router.currentRoute.value.query).toEqual({ nome: 'Bruno' })
    expect(aoMudar).toHaveBeenLastCalledWith({ nome: 'Bruno', tipo_id: undefined }, 1)
  })
})
