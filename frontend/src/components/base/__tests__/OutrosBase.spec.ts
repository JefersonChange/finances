/**
 * PROVA: [Spec 13 RN-11/RN-12] ToastHost (região aria-live, fechar), BaseTabs (setas trocam de
 *   aba), BaseSkeleton (escondido do leitor de tela) e ErrorBoundary (erro do filho não derruba a
 *   página e "Tentar de novo" recria).
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import BaseSkeleton from '../BaseSkeleton.vue'
import BaseTabs from '../BaseTabs.vue'
import ErrorBoundary from '../ErrorBoundary.vue'
import ToastHost from '../ToastHost.vue'

afterEach(() => {
  document.body.innerHTML = ''
})

describe('ToastHost', () => {
  it('fica numa região aria-live e emite fechar com o id', async () => {
    const wrapper = mount(ToastHost, {
      props: { itens: [{ id: 7, tipo: 'erro' as const, mensagem: 'Sem permissão' }] },
      attachTo: document.body,
    })
    const regiao = document.querySelector('[aria-live="polite"]')
    expect(regiao?.textContent).toContain('Erro:')
    expect(regiao?.textContent).toContain('Sem permissão')
    ;(document.querySelector('[aria-label="Fechar notificação"]') as HTMLButtonElement).click()
    expect(wrapper.emitted('fechar')?.[0]).toEqual([7])
    wrapper.unmount()
  })
})

describe('BaseTabs', () => {
  it('seta para a direita ativa a próxima aba', async () => {
    const wrapper = mount(BaseTabs<'CUSTO' | 'RETORNO'>, {
      props: {
        rotulo: 'Direção',
        abas: [
          { chave: 'CUSTO', rotulo: 'Gasto' },
          { chave: 'RETORNO', rotulo: 'Retorno' },
        ],
        modelValue: 'CUSTO',
      },
      slots: { CUSTO: '<p>lista de gastos</p>' },
    })
    expect(wrapper.get('[role="tab"][aria-selected="true"]').text()).toBe('Gasto')
    expect(wrapper.get('[role="tabpanel"]').text()).toBe('lista de gastos')
    await wrapper.get('[role="tab"]').trigger('keydown', { key: 'ArrowRight' })
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['RETORNO'])
  })
})

describe('BaseSkeleton', () => {
  it('é decorativo (aria-hidden)', () => {
    expect(mount(BaseSkeleton).attributes('aria-hidden')).toBe('true')
  })
})

describe('ErrorBoundary', () => {
  it('mostra a mensagem quando o filho quebra e recria ao tentar de novo', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined)
    let quebrar = true
    const Filho = defineComponent({
      setup() {
        if (quebrar) throw new Error('bug de exemplo')
        return () => h('p', 'conteúdo ok')
      },
    })
    const wrapper = mount(ErrorBoundary, { slots: { default: () => h(Filho) } })
    await nextTick()
    expect(wrapper.get('[role="alert"]').text()).toContain('Algo deu errado')

    quebrar = false
    await wrapper.get('button').trigger('click')
    expect(wrapper.text()).toContain('conteúdo ok')
  })
})
