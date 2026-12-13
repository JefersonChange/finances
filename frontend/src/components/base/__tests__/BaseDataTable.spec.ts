/**
 * PROVA: [Spec 13 RN-11] BaseDataTable<T> desenha colunas, usa o scoped slot `#cell-<coluna>`
 *   recebendo a linha tipada, e mostra os estados vazio, carregando e erro.
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import BaseDataTable from '../BaseDataTable.vue'

interface Pessoa {
  id: number
  nome: string
  ativo: boolean
}
const linhas: Pessoa[] = [
  { id: 1, nome: 'Ana Exemplo', ativo: true },
  { id: 2, nome: 'Bruno Exemplo', ativo: false },
]
const colunas = [
  { chave: 'nome', titulo: 'Nome' },
  { chave: 'ativo', titulo: 'Situação' },
]

describe('BaseDataTable', () => {
  it('desenha as linhas e usa o scoped slot da coluna', () => {
    const wrapper = mount(BaseDataTable<Pessoa>, {
      props: { colunas, linhas, legenda: 'Pessoas' },
      slots: {
        'cell-ativo': `<template #cell-ativo="{ linha }">{{ linha.ativo ? 'Sim' : 'Não' }}</template>`,
      },
    })
    // O Vue Test Utils troca o TransitionGroup por um stub; por isso buscamos <tr> com <td>.
    const celulas = wrapper
      .findAll('tr')
      .filter((tr) => tr.findAll('td').length > 0)
      .map((tr) => tr.findAll('td').map((td) => td.text()))
    expect(celulas).toEqual([
      ['Ana Exemplo', 'Sim'],
      ['Bruno Exemplo', 'Não'],
    ])
    expect(wrapper.get('caption').text()).toBe('Pessoas')
  })

  it('mostra o vazio, o carregando e o erro com "Tentar de novo"', async () => {
    const wrapper = mount(BaseDataTable<Pessoa>, {
      props: { colunas, linhas: [], legenda: 'Pessoas', mensagemVazio: 'Ninguém aqui.' },
    })
    expect(wrapper.text()).toContain('Ninguém aqui.')

    await wrapper.setProps({ carregando: true })
    expect(wrapper.find('tbody[aria-busy="true"]').exists()).toBe(true)

    await wrapper.setProps({ carregando: false, erro: 'Falhou.' })
    expect(wrapper.get('[role="alert"]').text()).toBe('Falhou.')
    await wrapper.get('button').trigger('click')
    expect(wrapper.emitted('tentarDeNovo')).toHaveLength(1)
  })

  it('aceita linhas sem id (relatórios) usando chaveLinha', () => {
    const wrapper = mount(BaseDataTable<{ mes: string; total: string }>, {
      props: {
        colunas: [
          { chave: 'mes', titulo: 'Mês' },
          { chave: 'total', titulo: 'Total' },
        ],
        linhas: [
          { mes: '2026-01', total: '10.00' },
          { mes: '2026-02', total: '20.00' },
        ],
        legenda: 'Resumo',
        chaveLinha: (l: { mes: string }) => l.mes,
      },
    })
    const celulas = wrapper
      .findAll('tr')
      .filter((tr) => tr.findAll('td').length > 0)
      .map((tr) => tr.findAll('td').map((td) => td.text()))
    expect(celulas).toEqual([
      ['2026-01', '10.00'],
      ['2026-02', '20.00'],
    ])
  })
})
