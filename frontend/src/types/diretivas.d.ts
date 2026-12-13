/**
 * O QUE É: tipos das diretivas globais registradas no main.ts.
 * POR QUE EXISTE: sem isto, o vue-tsc não sabe que `v-autofocus` e `v-click-outside` existem.
 * CONCEITOS: Module augmentation do Vue (GlobalDirectives).
 */
import type { vAutofocus } from '@/directives/autofocus'
import type { vClickOutside } from '@/directives/clickOutside'

declare module 'vue' {
  interface GlobalDirectives {
    vAutofocus: typeof vAutofocus
    vClickOutside: typeof vClickOutside
  }
}

export {}
