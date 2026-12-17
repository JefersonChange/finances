/**
 * PROVA: [Spec 16 RN-04] o painel entrega a cor em hexadecimal maiúsculo, o formato que o banco grava.
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import PainelCor from '../PainelCor.vue'

describe('PainelCor', () => {
  it('RN-04: clicar numa cor sugerida emite #RRGGBB', async () => {
    const wrapper = mount(PainelCor, {
      props: { modelValue: '#000000', nomeGrupo: 'Educação' },
    })

    await wrapper.get('[aria-label="Azul #1D4ED8"]').trigger('click')

    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['#1D4ED8'])
  })
})
