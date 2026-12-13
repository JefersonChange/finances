/**
 * O QUE É: diretiva `v-autofocus`: foca o elemento (ou o primeiro campo dentro dele) ao aparecer.
 * POR QUE EXISTE: ao abrir um modal ou formulário, o teclado já começa no primeiro campo
 *   (acessibilidade, Spec 13 RN-12). O atributo HTML `autofocus` não funciona em conteúdo que
 *   aparece depois do carregamento da página (SPA), por isso a diretiva.
 * QUEM USA: formulários e modais.
 * CONCEITOS: [Vue] Diretiva customizada com o gancho `mounted`.
 */
import type { Directive } from 'vue'

const SELETOR_FOCAVEL = 'input:not([type="hidden"]), select, textarea, button'

export const vAutofocus: Directive<HTMLElement> = {
  mounted(elemento) {
    const alvo = elemento.matches(SELETOR_FOCAVEL)
      ? elemento
      : elemento.querySelector<HTMLElement>(SELETOR_FOCAVEL)
    // requestAnimationFrame: espera o navegador desenhar (ex.: modal em Transition).
    requestAnimationFrame(() => alvo?.focus())
  },
}
