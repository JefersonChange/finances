/**
 * O QUE É: acompanha o status de documentos em processamento, consultando a API a cada 3 s.
 * POR QUE EXISTE: [Spec 05 seção 8] a fila mostra o andamento "ao vivo" sem WebSocket. Polling é
 *   simples e suficiente para poucos usuários (ADR 4).
 * QUEM USA: DocumentosFilaView, DocumentosEnvioView, RevisaoView (documento ainda processando).
 * CONCEITOS:
 *   - Só consulta documentos NÃO finais (RECEBIDO, NORMALIZANDO, EXTRAINDO); quando não sobra
 *     nenhum, para sozinho.
 *   - Aba oculta (`document.visibilityState`) → pausa; volta a consultar quando a aba reaparece.
 *   - Erro de rede: espera crescente (3 s, 6 s, 12 s... até 60 s) e um aviso discreto (`falhou`).
 *   - [Vue] onScopeDispose: limpa o timer quando o componente que usou o composable é destruído
 *     (funciona dentro de qualquer effectScope, não só de componentes).
 * VEJA TAMBÉM: services/api/documentos.ts (statusDocumentos), backend DocumentoController::status.
 */
import { onScopeDispose, ref, watch, type Ref } from 'vue'
import { statusDocumentos } from '@/services/api/documentos'
import { STATUS_EM_PROCESSAMENTO, type StatusLeve } from '@/types/documento'

export const INTERVALO_MS = 3000
const ESPERA_MAXIMA_MS = 60000

export function useExtractionStatus(
  /** Ids a acompanhar (reativo: a lista pode crescer, ex.: novos envios). */
  ids: Ref<number[]>,
  /** Chamado com cada status novo que chegou. */
  aoAtualizar: (status: StatusLeve) => void,
) {
  const ativos = ref(new Set<number>())
  const falhou = ref(false)
  let timer: ReturnType<typeof setTimeout> | null = null
  let espera = INTERVALO_MS
  let parado = false

  function agendar(ms: number) {
    if (timer) clearTimeout(timer)
    timer = null
    if (parado || ativos.value.size === 0 || document.visibilityState === 'hidden') return
    timer = setTimeout(() => void consultar(), ms)
  }

  async function consultar() {
    timer = null
    const lista = [...ativos.value]
    if (lista.length === 0) return
    try {
      const resposta = await statusDocumentos(lista)
      falhou.value = false
      espera = INTERVALO_MS
      for (const s of resposta) {
        aoAtualizar(s)
        if (!STATUS_EM_PROCESSAMENTO.includes(s.status)) ativos.value.delete(s.id)
      }
    } catch {
      falhou.value = true
      espera = Math.min(espera * 2, ESPERA_MAXIMA_MS)
    }
    agendar(espera)
  }

  /** Recomeça o acompanhamento de um documento (ex.: depois de "Reprocessar"). */
  function acompanhar(id: number) {
    ativos.value.add(id)
    agendar(INTERVALO_MS)
  }

  watch(
    ids,
    (novos) => {
      for (const id of novos) ativos.value.add(id)
      agendar(INTERVALO_MS)
    },
    { immediate: true },
  )

  function aoMudarVisibilidade() {
    if (document.visibilityState === 'visible') agendar(0)
    else if (timer) {
      clearTimeout(timer)
      timer = null
    }
  }
  document.addEventListener('visibilitychange', aoMudarVisibilidade)

  // [Vue] onScopeDispose: ver comentário no topo.
  onScopeDispose(() => {
    parado = true
    if (timer) clearTimeout(timer)
    document.removeEventListener('visibilitychange', aoMudarVisibilidade)
  })

  return { falhou, acompanhar }
}
