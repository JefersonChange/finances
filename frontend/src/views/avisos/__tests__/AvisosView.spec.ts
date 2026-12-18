/**
 * PROVA: [Spec 04 RN-20] a tela Avisos mostra a exclamação e a frase do lançamento sem
 *   comprovante, e o link de rascunho leva ao formulário onde o anexo entra.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import * as apiLancamentos from '@/services/api/lancamentos'
import { useAuthStore } from '@/stores/auth'
import type { Lancamento } from '@/types/lancamento'
import type { Papel } from '@/types/usuario'
import AvisosView from '../AvisosView.vue'

vi.mock('@/services/api/lancamentos')

const VAZIA = {
  data: [] as Lancamento[],
  meta: { current_page: 1, last_page: 1, per_page: 25, total: 0, from: null, to: null },
}

function lancamento(parcial: Partial<Lancamento>): Lancamento {
  return {
    id: 3,
    item_id: 7,
    item: { id: 7, nome: 'Cartão de crédito' },
    tipo: { id: 1, nome: 'Curso', direcao: 'CUSTO', descricao: null, ativo: true },
    direcao: 'CUSTO',
    descricao: 'Mensalidade',
    valor: '100.00',
    data_competencia: '2026-12-01',
    data_pagamento: null,
    observacao: null,
    origem: 'FORM',
    status: 'RASCUNHO',
    mes_fechado: false,
    documentos: [],
    ajusta_lancamento_id: null,
    criado_por: 1,
    aprovado_por: null,
    aprovado_em: null,
    rejeitado_por: null,
    rejeitado_em: null,
    motivo_rejeicao: null,
    desaprovado_por: null,
    desaprovado_em: null,
    motivo_desaprovacao: null,
    created_at: null,
    updated_at: null,
    ...parcial,
  }
}

async function montar(papel: Papel) {
  useAuthStore().usuario = { id: 1, name: 'Pessoa Teste', email: 'teste@exemplo.test', papel }
  const nada = { template: '<p />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/avisos', name: 'avisos', component: AvisosView },
      { path: '/itens', name: 'itens', component: nada },
      { path: '/itens/:itemId/custos', name: 'item-custos', component: nada },
      { path: '/itens/:itemId/custos/:id/editar', name: 'item-custo-editar', component: nada },
      { path: '/itens/:itemId/retornos', name: 'item-retornos', component: nada },
    ],
  })
  await router.push('/avisos')
  const wrapper = mount(AvisosView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('AvisosView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.resetAllMocks()
  })

  it('vazio: diz que não há lançamento sem comprovante', async () => {
    vi.mocked(apiLancamentos.listarLancamentos).mockResolvedValue(VAZIA)
    const wrapper = await montar('consulta')

    expect(apiLancamentos.listarLancamentos).toHaveBeenCalledWith({
      sem_comprovante: true,
      page: 1,
    })
    expect(wrapper.text()).toContain('Nenhum lançamento sem comprovante.')
  })

  it('mostra a exclamação e, para o revisor, abre o rascunho para anexar', async () => {
    vi.mocked(apiLancamentos.listarLancamentos).mockResolvedValue({
      ...VAZIA,
      data: [lancamento({})],
      meta: { ...VAZIA.meta, total: 1, from: 1, to: 1 },
    })
    const wrapper = await montar('revisor')

    expect(wrapper.text()).toContain('!')
    expect(wrapper.text()).toContain('Este lançamento não tem comprovante.')
    expect(wrapper.get('[aria-label="Anexar comprovante: Mensalidade"]').attributes('href')).toBe(
      '/itens/7/custos/3/editar',
    )
  })

  it('revisor de um aprovado também abre o formulário para anexar', async () => {
    vi.mocked(apiLancamentos.listarLancamentos).mockResolvedValue({
      ...VAZIA,
      data: [lancamento({ status: 'APROVADO' })],
      meta: { ...VAZIA.meta, total: 1, from: 1, to: 1 },
    })
    const wrapper = await montar('revisor')

    expect(wrapper.get('[aria-label="Anexar comprovante: Mensalidade"]').attributes('href')).toBe(
      '/itens/7/custos/3/editar',
    )
  })

  it('consulta vê o aviso e o link da lista, sem o formulário', async () => {
    vi.mocked(apiLancamentos.listarLancamentos).mockResolvedValue({
      ...VAZIA,
      data: [lancamento({})],
      meta: { ...VAZIA.meta, total: 1, from: 1, to: 1 },
    })
    const wrapper = await montar('consulta')

    expect(wrapper.text()).toContain('Este lançamento não tem comprovante.')
    expect(wrapper.get('[aria-label="Ver na lista: Mensalidade"]').attributes('href')).toBe(
      '/itens/7/custos',
    )
  })
})
