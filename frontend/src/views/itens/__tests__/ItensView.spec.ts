/**
 * PROVA: [Spec 02 seção 8] estados da lista de itens: vazio sem filtro (com exemplo e botão para
 *   admin), erro com "tentar de novo", e ações por papel (consulta vê as listas, sem Adicionar nem Editar).
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { erroHttp } from '@/services/api/__tests__/erroHttp'
import * as apiItens from '@/services/api/itens'
import { useAuthStore } from '@/stores/auth'
import type { Papel } from '@/types/usuario'
import type { Item } from '@/types/item'
import ItensView from '../ItensView.vue'

vi.mock('@/services/api/itens')

const VAZIA = {
  data: [] as Item[],
  meta: { current_page: 1, last_page: 1, per_page: 20, total: 0, from: null, to: null },
}
const CARTAO: Item = {
  id: 7,
  nome: 'Cartão de crédito',
  descricao: null,
  ativo: true,
  grupo_id: null,
  grupo: null,
  created_at: null,
  updated_at: null,
}

async function montar(papel: Papel) {
  useAuthStore().usuario = { id: 1, name: 'Pessoa Teste', email: 'teste@exemplo.test', papel }
  const nada = { template: '<p />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/itens', name: 'itens', component: ItensView },
      { path: '/itens/novo', name: 'item-novo', component: nada },
      { path: '/itens/:id', name: 'item-detalhe', component: nada },
      { path: '/itens/:id/editar', name: 'item-editar', component: nada },
      { path: '/itens/:itemId/custos', name: 'item-custos', component: nada },
      { path: '/itens/:itemId/custos/novo', name: 'item-custo-novo', component: nada },
      { path: '/itens/:itemId/retornos', name: 'item-retornos', component: nada },
      { path: '/itens/:itemId/retornos/novo', name: 'item-retorno-novo', component: nada },
    ],
  })
  await router.push('/itens')
  const wrapper = mount(ItensView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('ItensView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.resetAllMocks()
  })

  it('vazio sem filtro: mostra o exemplo e o botão de cadastrar para o admin', async () => {
    vi.mocked(apiItens.listarItens).mockResolvedValue(VAZIA)
    const wrapper = await montar('admin')

    expect(wrapper.text()).toContain('Nenhum item cadastrado. Ex.: cartão de crédito, curso, carro.')
    expect(wrapper.text()).toContain('Cadastrar o primeiro')
  })

  it('erro: mostra a mensagem e tenta de novo', async () => {
    vi.mocked(apiItens.listarItens).mockRejectedValueOnce(erroHttp(500, {}))
    const wrapper = await montar('consulta')

    expect(wrapper.text()).toContain('Não foi possível carregar os itens.')

    vi.mocked(apiItens.listarItens).mockResolvedValue(VAZIA)
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(apiItens.listarItens).toHaveBeenCalledTimes(2)
  })

  it('revisor vê Adicionar custo/retorno, mas não Editar nem Novo item', async () => {
    vi.mocked(apiItens.listarItens).mockResolvedValue({ ...VAZIA, data: [CARTAO] })
    const wrapper = await montar('revisor')

    expect(wrapper.text()).toContain('Custos')
    expect(wrapper.text()).toContain('Retornos')
    expect(wrapper.get('[aria-label="Ver custos de Cartão de crédito"]').attributes('href')).toBe(
      '/itens/7/custos',
    )
    expect(wrapper.text()).toContain('Adicionar custo')
    expect(wrapper.text()).toContain('Adicionar retorno')
    expect(wrapper.text()).not.toContain('Editar')
    expect(wrapper.text()).not.toContain('Excluir')
    expect(wrapper.text()).not.toContain('Novo item')
  })

  it('consulta vê as listas de custos e retornos, sem cadastrar nem editar o item', async () => {
    vi.mocked(apiItens.listarItens).mockResolvedValue({ ...VAZIA, data: [CARTAO] })
    const wrapper = await montar('consulta')

    expect(wrapper.text()).toContain('Cartão de crédito')
    expect(wrapper.get('[aria-label="Ver custos de Cartão de crédito"]').attributes('href')).toBe(
      '/itens/7/custos',
    )
    expect(wrapper.get('[aria-label="Ver retornos de Cartão de crédito"]').attributes('href')).toBe(
      '/itens/7/retornos',
    )
    expect(wrapper.text()).not.toContain('Adicionar custo')
    expect(wrapper.text()).not.toContain('Editar')
    expect(wrapper.text()).not.toContain('Excluir')
  })
})
