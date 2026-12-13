/**
 * PROVA: BaseButton desabilita e avisa (aria-busy) enquanto carrega, evitando clique duplo.
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import BaseButton from '../BaseButton.vue'

describe('BaseButton', () => {
  it('mostra o texto do slot e é type="button" por padrão', () => {
    const wrapper = mount(BaseButton, { slots: { default: 'Salvar' } })
    expect(wrapper.text()).toBe('Salvar')
    expect(wrapper.attributes('type')).toBe('button')
  })

  it('carregando: desabilitado e com aria-busy', () => {
    const wrapper = mount(BaseButton, { props: { carregando: true }, slots: { default: 'Salvar' } })
    expect(wrapper.attributes('disabled')).toBeDefined()
    expect(wrapper.attributes('aria-busy')).toBe('true')
  })
})
