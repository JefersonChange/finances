/**
 * PROVA: [Spec 13 RN-12] BaseModal é um diálogo acessível: role=dialog com título, foca o primeiro
 *   campo, fecha com Esc e devolve o foco a quem abriu.
 */
import { afterEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import BaseModal from '../BaseModal.vue'

afterEach(() => {
  document.body.innerHTML = ''
})

async function montarAberto() {
  const botaoQueAbriu = document.createElement('button')
  document.body.appendChild(botaoQueAbriu)
  botaoQueAbriu.focus()
  const wrapper = mount(BaseModal, {
    props: {
      titulo: 'Novo tipo',
      aberto: false,
      'onUpdate:aberto': (v: boolean) => wrapper.setProps({ aberto: v }),
    },
    slots: { default: '<input id="campo" />' },
    attachTo: document.body,
  })
  await wrapper.setProps({ aberto: true })
  await nextTick()
  return { wrapper, botaoQueAbriu }
}

describe('BaseModal', () => {
  it('tem role dialog ligado ao título e foca o primeiro elemento', async () => {
    const { wrapper } = await montarAberto()
    const dialogo = document.querySelector('[role="dialog"]')
    expect(dialogo?.getAttribute('aria-modal')).toBe('true')
    const titulo = document.getElementById(dialogo?.getAttribute('aria-labelledby') ?? '')
    expect(titulo?.textContent).toBe('Novo tipo')
    // O primeiro focável é o botão "Fechar" do cabeçalho.
    expect(document.activeElement?.getAttribute('aria-label')).toBe('Fechar')
    wrapper.unmount()
  })

  it('Esc fecha e devolve o foco a quem abriu', async () => {
    const { wrapper, botaoQueAbriu } = await montarAberto()
    document
      .querySelector('[role="dialog"]')
      ?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await nextTick()
    expect(wrapper.emitted('update:aberto')?.at(-1)).toEqual([false])
    await nextTick()
    expect(document.activeElement).toBe(botaoQueAbriu)
    wrapper.unmount()
  })
})
