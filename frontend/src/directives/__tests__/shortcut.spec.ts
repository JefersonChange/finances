/**
 * PROVA: [Spec 08 seção 8] v-shortcut clica no botão com a combinação certa, ignora botão
 *   desabilitado, anuncia o atalho (aria-keyshortcuts) e para de ouvir ao desmontar.
 */
import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, h, ref, withDirectives } from 'vue'
import { vShortcut } from '../shortcut'

function montar(desabilitado = false) {
  const clique = vi.fn<() => void>()
  const travado = ref(desabilitado)
  const wrapper = mount(
    defineComponent({
      setup: () => () =>
        withDirectives(h('button', { disabled: travado.value, onClick: clique }, 'Aprovar'), [
          [vShortcut, 'ctrl+enter'],
        ]),
    }),
    { attachTo: document.body },
  )
  return { wrapper, clique, travado }
}

const teclar = (init: KeyboardEventInit) => window.dispatchEvent(new KeyboardEvent('keydown', init))

describe('v-shortcut', () => {
  it('Ctrl+Enter clica; Enter sozinho não', () => {
    const { wrapper, clique } = montar()
    teclar({ key: 'Enter' })
    teclar({ key: 'Enter', ctrlKey: true })
    expect(clique).toHaveBeenCalledTimes(1)
    expect(wrapper.get('button').attributes('aria-keyshortcuts')).toBe('Control+Enter')
    wrapper.unmount()
  })

  it('botão desabilitado não é acionado e, desmontado, não ouve mais', () => {
    const { wrapper, clique } = montar(true)
    teclar({ key: 'Enter', ctrlKey: true })
    wrapper.unmount()
    teclar({ key: 'Enter', ctrlKey: true })
    expect(clique).not.toHaveBeenCalled()
  })
})
