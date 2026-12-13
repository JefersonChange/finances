/**
 * O QUE É: diretiva `v-shortcut="'ctrl+enter'"`: clica no elemento quando a combinação é teclada.
 * POR QUE EXISTE: [Spec 08 seção 8] o atalho fica escrito NO botão que ele aciona (fácil de achar)
 *   e respeita o estado do botão: botão desabilitado não é acionado pelo atalho.
 * QUEM USA: RevisaoView (Aprovar, Salvar rascunho).
 * CONCEITOS:
 *   - [Vue] Diretiva com `mounted`, `updated` e `unmounted`: o valor pode mudar e o ouvinte é
 *     removido junto com o elemento. Também escreve `aria-keyshortcuts` (leitor de tela anuncia).
 *   - O ouvinte fica guardado num WeakMap (some quando o elemento é coletado).
 */
import type { Directive } from 'vue'
import { combinacaoDoEvento } from '@/composables/useKeyboardShortcuts'

const ouvintes = new WeakMap<HTMLElement, (e: KeyboardEvent) => void>()

/** "ctrl+enter" → "Control+Enter" (formato do aria-keyshortcuts). */
function paraAria(combinacao: string): string {
  return combinacao
    .split('+')
    .map(
      (p) =>
        ({ ctrl: 'Control', alt: 'Alt', shift: 'Shift' })[p] ??
        p.charAt(0).toUpperCase() + p.slice(1),
    )
    .join('+')
}

function ligar(elemento: HTMLElement, combinacao: string) {
  desligar(elemento)
  const ouvinte = (evento: KeyboardEvent) => {
    if (combinacaoDoEvento(evento) !== combinacao) return
    if (elemento.hasAttribute('disabled') || !elemento.isConnected) return
    evento.preventDefault()
    elemento.click()
  }
  ouvintes.set(elemento, ouvinte)
  window.addEventListener('keydown', ouvinte)
  elemento.setAttribute('aria-keyshortcuts', paraAria(combinacao))
}

function desligar(elemento: HTMLElement) {
  const anterior = ouvintes.get(elemento)
  if (anterior) window.removeEventListener('keydown', anterior)
  ouvintes.delete(elemento)
}

export const vShortcut: Directive<HTMLElement, string> = {
  mounted(elemento, { value }) {
    ligar(elemento, value)
  },
  updated(elemento, { value, oldValue }) {
    if (value !== oldValue) ligar(elemento, value)
  },
  unmounted(elemento) {
    desligar(elemento)
  },
}
