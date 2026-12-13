/**
 * PROVA: [Spec 08 seção 8] zoom em passos com limites, rotação em 90°, página dentro do intervalo.
 */
import { describe, expect, it } from 'vitest'
import { useDocumentViewer, ZOOM_MAXIMO, ZOOM_MINIMO } from '../useDocumentViewer'

describe('useDocumentViewer', () => {
  it('zoom respeita os limites', () => {
    const v = useDocumentViewer(() => 1)
    for (let i = 0; i < 50; i++) v.aproximar()
    expect(v.zoom.value).toBe(ZOOM_MAXIMO)
    for (let i = 0; i < 50; i++) v.afastar()
    expect(v.zoom.value).toBe(ZOOM_MINIMO)
  })

  it('gira de 90 em 90 e volta a 0', () => {
    const v = useDocumentViewer(() => 1)
    v.girar()
    v.girar()
    v.girar()
    expect(v.rotacao.value).toBe(270)
    v.girar()
    expect(v.rotacao.value).toBe(0)
  })

  it('página fica entre 1 e o total; trocar de página zera o arraste', () => {
    const v = useDocumentViewer(() => 3)
    v.mover(10, 20)
    v.irPara(9)
    expect(v.pagina.value).toBe(3)
    expect(v.deslocamento.value).toEqual({ x: 0, y: 0 })
    v.irPara(0)
    expect(v.pagina.value).toBe(1)
    expect(v.transformacao.value).toBe('translate(0px, 0px) scale(1) rotate(0deg)')
  })
})
