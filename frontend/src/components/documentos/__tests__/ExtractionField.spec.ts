/**
 * PROVA: [Spec 08 RN-05] a confiança aparece em TEXTO (não só cor), com a fonte; focar o campo
 *   avisa o ContextoRevisao (destaque no documento).
 */
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import ExtractionField from '../ExtractionField.vue'
import { CHAVE_CONTEXTO_REVISAO, type ContextoRevisao } from '../contextoRevisao'

function montar(confianca: string) {
  const campoAtivo = ref<string | null>(null)
  const contexto: ContextoRevisao = {
    campoAtivo,
    retangulos: ref({}),
    ativar: (c) => (campoAtivo.value = c),
    focarCampo: () => undefined,
  }
  const wrapper = mount(ExtractionField, {
    props: {
      nome: 'valor_total',
      rotulo: 'Valor total',
      modelValue: '95,00',
      extraido: { valor: '95.00', confianca, fonte: 'PDF_TEXTO', bbox: null },
    },
    global: { provide: { [CHAVE_CONTEXTO_REVISAO as symbol]: contexto } },
  })
  return { wrapper, campoAtivo }
}

describe('ExtractionField', () => {
  it.each([
    ['1.00', 'confiança alta'],
    ['0.80', 'confiança média'],
    ['0.30', 'confiança baixa'],
  ])('confiança %s → "%s" e a fonte', (valor, texto) => {
    const { wrapper } = montar(valor)
    expect(wrapper.text()).toContain(texto)
    expect(wrapper.text()).toContain('Texto do PDF')
  })

  it('focar o campo ativa o destaque', async () => {
    const { wrapper, campoAtivo } = montar('1.00')
    await wrapper.get('input').trigger('focus')
    expect(campoAtivo.value).toBe('valor_total')
    await wrapper.get('input').trigger('blur')
    expect(campoAtivo.value).toBeNull()
  })
})
