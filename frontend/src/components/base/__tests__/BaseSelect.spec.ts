/**
 * PROVA: [Spec 13 RN-11/RN-12] BaseSelect liga o label, mantém o tipo do valor (number continua
 *   number) e agrupa opções em <optgroup>.
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import BaseSelect from '../BaseSelect.vue'

const opcoes = [
  { valor: 10, rotulo: 'Salário', grupo: 'Gasto' },
  { valor: 20, rotulo: 'Vendas', grupo: 'Retorno' },
]

describe('BaseSelect', () => {
  it('liga o label e emite o valor com o tipo original', async () => {
    const wrapper = mount(BaseSelect<number>, {
      props: { label: 'Tipo', opcoes, modelValue: null, vazio: 'Todos' },
    })
    expect(wrapper.get('label').attributes('for')).toBe(wrapper.get('select').attributes('id'))
    await wrapper.get('select').setValue('1')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([20])
  })

  it('opção vazia emite null e grupos viram optgroup', async () => {
    const wrapper = mount(BaseSelect<number>, {
      props: { label: 'Tipo', opcoes, modelValue: 10, vazio: 'Todos' },
    })
    expect(wrapper.findAll('optgroup').map((g) => g.attributes('label'))).toEqual([
      'Gasto',
      'Retorno',
    ])
    await wrapper.get('select').setValue('')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([null])
  })
})
