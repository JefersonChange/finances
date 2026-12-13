/**
 * O QUE É: estado do visualizador de documento: zoom, deslocamento (pan), rotação e página atual.
 * POR QUE EXISTE: [Spec 08 seção 8] separa a matemática do visualizador do desenho (DocumentViewer),
 *   o que permite testar zoom/pan/rotação sem navegador.
 * QUEM USA: components/documentos/DocumentViewer.vue.
 * CONCEITOS:
 *   - Zoom em PASSOS inteiros de porcentagem (25% a 400%), sem acumular erro de arredondamento.
 *   - Rotação em múltiplos de 90°.
 *   - [Vue] readonly: quem usa o composable lê o estado, mas só muda pelas funções.
 */
import { computed, readonly, ref } from 'vue'

export const ZOOM_MINIMO = 25
export const ZOOM_MAXIMO = 400
const PASSO = 25

export function useDocumentViewer(totalPaginas: () => number) {
  const zoom = ref(100)
  const rotacao = ref<0 | 90 | 180 | 270>(0)
  const deslocamento = ref({ x: 0, y: 0 })
  const pagina = ref(1)

  const limitar = (v: number, min: number, max: number) => Math.min(max, Math.max(min, v))

  function aproximar() {
    zoom.value = limitar(zoom.value + PASSO, ZOOM_MINIMO, ZOOM_MAXIMO)
  }
  function afastar() {
    zoom.value = limitar(zoom.value - PASSO, ZOOM_MINIMO, ZOOM_MAXIMO)
  }
  function girar() {
    rotacao.value = ((rotacao.value + 90) % 360) as 0 | 90 | 180 | 270
  }
  function restaurar() {
    zoom.value = 100
    rotacao.value = 0
    deslocamento.value = { x: 0, y: 0 }
  }
  function mover(dx: number, dy: number) {
    deslocamento.value = { x: deslocamento.value.x + dx, y: deslocamento.value.y + dy }
  }
  function irPara(numero: number) {
    pagina.value = limitar(numero, 1, Math.max(1, totalPaginas()))
    deslocamento.value = { x: 0, y: 0 }
  }

  const transformacao = computed(
    () =>
      `translate(${deslocamento.value.x}px, ${deslocamento.value.y}px) scale(${zoom.value / 100}) rotate(${rotacao.value}deg)`,
  )

  return {
    zoom: readonly(zoom),
    rotacao: readonly(rotacao),
    deslocamento: readonly(deslocamento),
    pagina: readonly(pagina),
    transformacao,
    aproximar,
    afastar,
    girar,
    restaurar,
    mover,
    irPara,
  }
}
