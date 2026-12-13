/**
 * PROVA: [Spec 13 RN-09] [Invariante I5] MoneyInput mostra "R$ 1.234,56" para 123456 centavos,
 *   emite centavos inteiros, aceita colagem no formato brasileiro e mantém o último valor bom
 *   quando o texto é inválido.
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import MoneyInput from '../MoneyInput.vue'
import { centavos, decimalParaCentavos } from '@/utils/dinheiro'

const semNbsp = (t: string) => t.replace(/ /g, ' ')

describe('MoneyInput', () => {
  it('RN-09: valor "1234.56" da API aparece como R$ 1.234,56', () => {
    const wrapper = mount(MoneyInput, {
      props: { label: 'Valor', modelValue: decimalParaCentavos('1234.56') },
    })
    expect(semNbsp((wrapper.get('input').element as HTMLInputElement).value)).toBe('R$ 1.234,56')
  })

  it('emite centavos inteiros ao digitar', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Valor', modelValue: null } })
    await wrapper.get('input').setValue('1.234,56')
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([123456])
  })

  it('aceita colagem "R$ 1.234,56"', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Valor', modelValue: null } })
    await wrapper.get('input').setValue('R$ 1.234,56')
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([123456])
  })

  it('"1,2,3" mantém o último valor válido e mostra erro', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Valor', modelValue: centavos(500) } })
    await wrapper.get('input').setValue('1,2,3')
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()
    expect(wrapper.text()).toContain('Valor inválido')
    expect(wrapper.get('input').attributes('aria-invalid')).toBe('true')
  })

  it('recusa negativo quando não é permitido', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Valor', modelValue: null } })
    await wrapper.get('input').setValue('-10')
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()
  })
})
