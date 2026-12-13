/**
 * PROVA: [Spec 05 seção 8] o polling consulta só documentos em processamento, para quando todos
 *   terminam, pausa com a aba oculta e espera mais depois de erro de rede.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope, nextTick, ref } from 'vue'
import type { StatusLeve } from '@/types/documento'

const statusDocumentos = vi.fn<(ids: number[]) => Promise<StatusLeve[]>>()
vi.mock('@/services/api/documentos', () => ({
  statusDocumentos: (ids: number[]) => statusDocumentos(ids),
}))

const { useExtractionStatus, INTERVALO_MS } = await import('../useExtractionStatus')

const leve = (id: number, status: StatusLeve['status']): StatusLeve => ({
  id,
  status,
  version: 1,
  erro: null,
  revisando_por: null,
})

function definirVisibilidade(estado: 'visible' | 'hidden') {
  Object.defineProperty(document, 'visibilityState', { value: estado, configurable: true })
  document.dispatchEvent(new Event('visibilitychange'))
}

describe('useExtractionStatus', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    statusDocumentos.mockReset()
    definirVisibilidade('visible')
  })
  afterEach(() => vi.useRealTimers())

  it('consulta a cada 3 s e para quando o documento chega a um status final', async () => {
    statusDocumentos
      .mockResolvedValueOnce([leve(1, 'EXTRAINDO')])
      .mockResolvedValueOnce([leve(1, 'AGUARDANDO_REVISAO')])
    const recebidos: string[] = []
    const escopo = effectScope()
    escopo.run(() => useExtractionStatus(ref([1]), (s) => recebidos.push(s.status)))
    await nextTick()

    await vi.advanceTimersByTimeAsync(INTERVALO_MS)
    await vi.advanceTimersByTimeAsync(INTERVALO_MS)
    await vi.advanceTimersByTimeAsync(INTERVALO_MS * 5)

    expect(recebidos).toEqual(['EXTRAINDO', 'AGUARDANDO_REVISAO'])
    expect(statusDocumentos).toHaveBeenCalledTimes(2)
    escopo.stop()
  })

  it('aba oculta pausa; ao voltar, consulta na hora', async () => {
    statusDocumentos.mockResolvedValue([leve(1, 'EXTRAINDO')])
    const escopo = effectScope()
    escopo.run(() => useExtractionStatus(ref([1]), () => undefined))
    await nextTick()

    definirVisibilidade('hidden')
    await vi.advanceTimersByTimeAsync(INTERVALO_MS * 10)
    expect(statusDocumentos).not.toHaveBeenCalled()

    definirVisibilidade('visible')
    await vi.advanceTimersByTimeAsync(0)
    expect(statusDocumentos).toHaveBeenCalledTimes(1)
    escopo.stop()
  })

  it('erro de rede: marca `falhou` e dobra a espera', async () => {
    statusDocumentos
      .mockRejectedValueOnce(new Error('rede'))
      .mockResolvedValue([leve(1, 'EXTRAINDO')])
    const escopo = effectScope()
    const api = escopo.run(() => useExtractionStatus(ref([1]), () => undefined))!
    await nextTick()

    await vi.advanceTimersByTimeAsync(INTERVALO_MS)
    expect(api.falhou.value).toBe(true)
    await vi.advanceTimersByTimeAsync(INTERVALO_MS)
    expect(statusDocumentos).toHaveBeenCalledTimes(1) // ainda esperando os 6 s
    await vi.advanceTimersByTimeAsync(INTERVALO_MS)
    expect(statusDocumentos).toHaveBeenCalledTimes(2)
    expect(api.falhou.value).toBe(false)
    escopo.stop()
  })
})
