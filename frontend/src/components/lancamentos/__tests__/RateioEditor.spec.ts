/**
 * PROVA: [Spec 04 seção 8] [Invariante "rateio soma 100"] RateioEditor soma em centésimos exatos,
 *   avisa quando Σ ≠ 100, divide igualmente com a sobra na primeira linha, mostra a prévia em R$
 *   com a regra da view (RN-11) e mostra o erro 422 na linha certa (Spec 13 RN-07).
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import RateioEditor, { type LinhaRateioForm } from '../RateioEditor.vue'
import { centavos } from '@/utils/dinheiro'

const funcionarios = [
  { id: 1, nome: 'Ana Exemplo' },
  { id: 2, nome: 'Bruno Exemplo' },
  { id: 3, nome: 'Carla Exemplo' },
]

function montar(linhas: LinhaRateioForm[], extras: Record<string, unknown> = {}) {
  const wrapper = mount(RateioEditor, {
    props: {
      funcionarios,
      modelValue: linhas,
      'onUpdate:modelValue': (v: LinhaRateioForm[]) => wrapper.setProps({ modelValue: v }),
      ...extras,
    },
  })
  return wrapper
}

describe('RateioEditor', () => {
  it('soma 33,33 + 33,33 + 33,34 = 100% exatamente, sem aviso', () => {
    const wrapper = montar([
      { funcionario_id: 1, percentual: '33.33' },
      { funcionario_id: 2, percentual: '33.33' },
      { funcionario_id: 3, percentual: '33.34' },
    ])
    expect(wrapper.get('[data-testid="soma-rateio"]').text()).toContain('100,00%')
    expect(wrapper.get('[aria-live="polite"]').text()).toBe('')
  })

  it('avisa quando a soma não dá 100', () => {
    const wrapper = montar([
      { funcionario_id: 1, percentual: '50' },
      { funcionario_id: 2, percentual: '30' },
    ])
    expect(wrapper.get('[aria-live="polite"]').text()).toContain('80,00%')
  })

  it('"Dividir igualmente" em 3 dá 33,34 / 33,33 / 33,33', async () => {
    const wrapper = montar([
      { funcionario_id: 1, percentual: '' },
      { funcionario_id: 2, percentual: '' },
      { funcionario_id: 3, percentual: '' },
    ])
    const botao = wrapper.findAll('button').find((b) => b.text() === 'Dividir igualmente')
    await botao?.trigger('click')
    const ultima = wrapper.emitted<LinhaRateioForm[][]>('update:modelValue')?.at(-1)?.[0]
    expect(ultima?.map((l) => l.percentual)).toEqual(['33.34', '33.33', '33.33'])
  })

  it('RN-11: prévia de R$ 10,00 em 3 partes mostra 3,34 + 3,33 + 3,33', () => {
    const wrapper = montar(
      [
        { funcionario_id: 1, percentual: '33.34' },
        { funcionario_id: 2, percentual: '33.33' },
        { funcionario_id: 3, percentual: '33.33' },
      ],
      { valor: centavos(1000) },
    )
    const partes = wrapper
      .findAll('[aria-label="Valor da parte"]')
      .map((p) => p.text().replace(/ /g, ' '))
    expect(partes).toEqual(['R$ 3,34', 'R$ 3,33', 'R$ 3,33'])
  })

  it('Spec 13 RN-07: erro 422 em rateios[1].percentual aparece na segunda linha', () => {
    const wrapper = montar(
      [
        { funcionario_id: 1, percentual: '50' },
        { funcionario_id: 2, percentual: 'x' },
      ],
      { erros: { 'rateios[1].percentual': 'Use um percentual com até 2 casas decimais.' } },
    )
    expect(wrapper.find('#rateio-erro-0').exists()).toBe(false)
    expect(wrapper.get('#rateio-erro-1').text()).toContain('2 casas decimais')
    expect(wrapper.get('#rateio-percentual-1').attributes('aria-invalid')).toBe('true')
  })
})
