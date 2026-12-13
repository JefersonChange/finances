/**
 * PROVA: [Spec 13 RN-11/RN-12] BaseInput tem label ligado ao campo, erro acessível e v-model (com .trim).
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import BaseInput from '../BaseInput.vue'

describe('BaseInput', () => {
  it('liga o <label> ao <input> pelo id', () => {
    const wrapper = mount(BaseInput, { props: { label: 'E-mail' } })
    const id = wrapper.get('input').attributes('id')
    expect(wrapper.get('label').attributes('for')).toBe(id)
  })

  it('emite o valor digitado (v-model)', async () => {
    const wrapper = mount(BaseInput, { props: { label: 'Nome', modelValue: '' } })
    await wrapper.get('input').setValue('Ana')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['Ana'])
  })

  it('com o modificador trim, remove espaços nas pontas', async () => {
    const wrapper = mount(BaseInput, {
      props: { label: 'Nome', modelValue: '', modelModifiers: { trim: true } },
    })
    await wrapper.get('input').setValue('  Ana  ')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['Ana'])
  })

  it('mostra o erro, marca aria-invalid e liga a mensagem por aria-describedby', () => {
    const wrapper = mount(BaseInput, { props: { label: 'E-mail', erro: 'Informe o e-mail.' } })
    const input = wrapper.get('input')
    expect(input.attributes('aria-invalid')).toBe('true')
    const idErro = input.attributes('aria-describedby')
    expect(wrapper.get(`#${idErro}`).text()).toBe('Informe o e-mail.')
  })
})
