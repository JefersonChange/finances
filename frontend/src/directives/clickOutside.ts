/**
 * O QUE É: diretiva `v-click-outside="fechar"`: chama a função quando há clique fora do elemento.
 * POR QUE EXISTE: modais e menus fecham ao clicar fora (Spec 13, tabela de recursos do Vue).
 * QUEM USA: BaseModal (painel do modal).
 * CONCEITOS:
 *   - [Vue] Diretiva customizada: objeto com ganchos (mounted, unmounted) que recebem o elemento
 *     real do DOM. Serve para comportamento ligado ao DOM que não cabe num componente.
 *   - pointerdown (e não click): se a pessoa começar a seleção de texto dentro do modal e soltar
 *     fora, não fecha.
 * VEJA TAMBÉM: directives/autofocus.ts, main.ts (registro global).
 */
import type { Directive } from 'vue'

type Manipulador = (evento: PointerEvent) => void

const ouvintes = new WeakMap<HTMLElement, (evento: PointerEvent) => void>()

export const vClickOutside: Directive<HTMLElement, Manipulador> = {
  mounted(elemento, binding) {
    const ouvinte = (evento: PointerEvent) => {
      if (evento.target instanceof Node && !elemento.contains(evento.target)) {
        binding.value(evento)
      }
    }
    ouvintes.set(elemento, ouvinte)
    document.addEventListener('pointerdown', ouvinte)
  },
  unmounted(elemento) {
    const ouvinte = ouvintes.get(elemento)
    if (ouvinte) {
      document.removeEventListener('pointerdown', ouvinte)
    }
  },
}
