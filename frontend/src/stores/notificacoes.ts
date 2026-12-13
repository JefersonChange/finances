/**
 * O QUE É: fila de notificações (toasts) do app.
 * POR QUE EXISTE: qualquer tela, composable ou o cliente HTTP (403, 5xx) avisa algo à pessoa
 *   chamando `notificar(...)`; o ToastHost no AppLayout desenha a lista.
 * QUEM USA: views, main.ts (erros globais da API), AppLayout (passa `itens` ao ToastHost).
 * CONCEITOS:
 *   - [Vue] Pinia setup store com estado (ref) e ações (funções).
 *   - Cada toast some sozinho depois de alguns segundos; erros ficam mais tempo.
 * VEJA TAMBÉM: components/base/ToastHost.vue.
 */
import { ref } from 'vue'
import { defineStore } from 'pinia'
import type { ItemToast } from '@/components/base/ToastHost.vue'

type NovoToast = Omit<ItemToast, 'id'>

export const useNotificacoesStore = defineStore('notificacoes', () => {
  const itens = ref<ItemToast[]>([])
  let proximoId = 1

  function notificar(toast: NovoToast, duracaoMs = toast.tipo === 'erro' ? 8000 : 4000): number {
    const id = proximoId++
    itens.value.push({ ...toast, id })
    if (duracaoMs > 0) {
      setTimeout(() => fechar(id), duracaoMs)
    }
    return id
  }

  function fechar(id: number): void {
    itens.value = itens.value.filter((t) => t.id !== id)
  }

  const sucesso = (mensagem: string) => notificar({ tipo: 'sucesso', mensagem })
  const erro = (mensagem: string, acao?: { rotulo: string; executar: () => void }) =>
    notificar({ tipo: 'erro', mensagem, rotuloAcao: acao?.rotulo, acao: acao?.executar })

  return { itens, notificar, fechar, sucesso, erro }
})
