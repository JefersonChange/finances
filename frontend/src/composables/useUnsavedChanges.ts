/**
 * O QUE É: aviso de "alterações não salvas" ao sair de um formulário.
 * POR QUE EXISTE: [Spec 02 seção 8] quem preencheu metade de um lançamento e clicou noutro menu
 *   sem querer não pode perder o que digitou sem pelo menos ser perguntado.
 * QUEM USA: FuncionarioFormView, LancamentoFormView.
 * CONCEITOS:
 *   - [Vue] onBeforeRouteLeave: guard de rota dentro do componente; devolver `false` cancela a
 *     navegação dentro da SPA.
 *   - beforeunload: evento do navegador para fechar a aba ou recarregar (fora do controle do router).
 *   - `liberar()`: depois de salvar com sucesso, a navegação para a lista não deve perguntar nada.
 * VEJA TAMBÉM: router/index.ts (guards globais).
 */
import { onBeforeUnmount, onMounted, type Ref } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'

export function useUnsavedChanges(
  sujo: Ref<boolean>,
  mensagem = 'Há alterações não salvas. Sair mesmo assim?',
) {
  let liberado = false

  // [Vue] onBeforeRouteLeave: perguntar antes de trocar de página na SPA.
  onBeforeRouteLeave(() => {
    if (liberado || !sujo.value) {
      return true
    }
    return window.confirm(mensagem)
  })

  function aoFecharAba(evento: BeforeUnloadEvent): void {
    if (!liberado && sujo.value) {
      evento.preventDefault()
    }
  }

  onMounted(() => window.addEventListener('beforeunload', aoFecharAba))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', aoFecharAba))

  /** Chame depois de salvar, antes de navegar. */
  function liberar(): void {
    liberado = true
  }

  return { liberar }
}
