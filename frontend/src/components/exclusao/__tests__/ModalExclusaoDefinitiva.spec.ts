/**
 * PROVA: [Spec 02 RN-04] o botão de excluir só liga depois do checkbox.
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import ModalExclusaoDefinitiva from '../ModalExclusaoDefinitiva.vue'

describe('ModalExclusaoDefinitiva', () => {
  it('não deixa excluir até a pessoa marcar que entendeu', async () => {
    const wrapper = mount(ModalExclusaoDefinitiva, {
      props: {
        aberto: true,
        titulo: 'Excluir item',
        nome: 'Carro',
        oQueSome: 'Saem os lançamentos.',
      },
      global: {
        stubs: {
          BaseModal: {
            template: '<div><slot /><div><slot name="rodape" /></div></div>',
          },
        },
      },
    })

    const botao = wrapper.findAll('button').find((b) => b.text() === 'Excluir de vez')
    if (!botao) {
      throw new Error('Botão Excluir de vez não apareceu')
    }
    expect((botao.element as HTMLButtonElement).disabled).toBe(true)

    await wrapper.get('input[type="checkbox"]').setValue(true)
    expect((botao.element as HTMLButtonElement).disabled).toBe(false)
  })
})
