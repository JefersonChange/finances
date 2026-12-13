/**
 * O QUE É: tipos das diretivas globais registradas no main.ts.
 * POR QUE EXISTE: sem isto, o vue-tsc não sabe que `v-autofocus`, `v-click-outside` e `v-shortcut` existem.
 * CONCEITOS: Module augmentation do Vue (GlobalDirectives).
 */
import type { vAutofocus } from '@/directives/autofocus'
import type { vClickOutside } from '@/directives/clickOutside'
import type { vShortcut } from '@/directives/shortcut'

declare module 'vue' {
  interface GlobalDirectives {
    vAutofocus: typeof vAutofocus
    vClickOutside: typeof vClickOutside
    vShortcut: typeof vShortcut
  }
}

export {}
