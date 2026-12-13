<!--
  O QUE É: visualizador do documento na revisão: página desenhada num <canvas>, zoom, arrastar,
    girar, trocar de página e os retângulos (bbox) dos campos por cima, num <svg>.
  POR QUE EXISTE: [Spec 08 seção 8] conferir o valor lido olhando o lugar exato no papel.
  QUEM USA: RevisaoView, carregado com defineAsyncComponent dentro de <Suspense>.
  CONCEITOS:
    - [Decisão] As páginas já chegam como imagem (PNG/JPEG gerados pelo backend na normalização,
      Spec 05 RN-06). Por isso NÃO usamos pdf.js: o mesmo desenho serve para foto e PDF, o bundle
      fica menor e nenhum PDF é interpretado no navegador. Ver docs/adr/0004 e o histórico da Spec 08.
    - [Vue] useTemplateRef: acesso tipado ao <canvas> para desenhar a imagem.
    - [Vue] async setup (top-level await): o componente espera a 1ª página carregar; enquanto isso
      o <Suspense> da RevisaoView mostra o skeleton.
    - [Vue] Transition: troca de página com fade.
    - [Vue] inject (ContextoRevisao): o retângulo do campo em foco fica destacado; clicar num
      retângulo foca o campo correspondente no formulário.
    - Só a página atual é desenhada; as vizinhas são pré-carregadas (nota de 30 páginas).
    - Coordenadas do bbox são frações 0–1 da página: o <svg> usa viewBox "0 0 1 1" e acompanha o
      zoom e a rotação junto com o canvas (mesmo elemento transformado).
-->
<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import { useDocumentViewer } from '@/composables/useDocumentViewer'
import type { PaginaImagem } from '@/types/documento'
import { injetarContextoRevisao } from './contextoRevisao'

const props = defineProps<{ paginas: PaginaImagem[]; nomeArquivo: string }>()

const contexto = injetarContextoRevisao()
const visor = useDocumentViewer(() => props.paginas.length)
const canvas = useTemplateRef<HTMLCanvasElement>('canvas')
const falhaImagem = ref(false)
const cache = new Map<number, Promise<HTMLImageElement>>()

function carregarImagem(numero: number): Promise<HTMLImageElement> {
  const existente = cache.get(numero)
  if (existente) return existente
  const pagina = props.paginas.find((p) => p.numero === numero)
  const promessa = new Promise<HTMLImageElement>((resolver, rejeitar) => {
    if (!pagina) return rejeitar(new Error('página inexistente'))
    const imagem = new Image()
    imagem.onload = () => resolver(imagem)
    imagem.onerror = () => rejeitar(new Error('imagem não carregou'))
    imagem.src = pagina.url
  })
  cache.set(numero, promessa)
  return promessa
}

async function desenhar(numero: number) {
  try {
    const imagem = await carregarImagem(numero)
    falhaImagem.value = false
    const alvo = canvas.value
    if (!alvo) return
    alvo.width = imagem.naturalWidth
    alvo.height = imagem.naturalHeight
    alvo.getContext('2d')?.drawImage(imagem, 0, 0)
    // Pré-carrega as vizinhas (não desenha).
    for (const vizinha of [numero - 1, numero + 1]) {
      if (vizinha >= 1 && vizinha <= props.paginas.length)
        void carregarImagem(vizinha).catch(() => undefined)
    }
  } catch {
    falhaImagem.value = true
  }
}

// [Vue] top-level await: ver comentário no topo.
if (props.paginas.length > 0) {
  await carregarImagem(1).catch(() => {
    falhaImagem.value = true
  })
}
watch([() => visor.pagina.value, canvas], ([numero]) => void desenhar(numero), { immediate: true })

const retangulosDaPagina = computed(() =>
  Object.entries(contexto.retangulos.value)
    .filter(([, b]) => b.pagina === visor.pagina.value)
    .map(([campo, b]) => ({
      campo,
      x: Number(b.x),
      y: Number(b.y),
      w: Number(b.w),
      h: Number(b.h),
    })),
)

// ---- Arrastar (pan) ----
let arrastando: { x: number; y: number } | null = null
function iniciarArraste(evento: PointerEvent) {
  arrastando = { x: evento.clientX, y: evento.clientY }
  ;(evento.currentTarget as HTMLElement).setPointerCapture(evento.pointerId)
}
function arrastar(evento: PointerEvent) {
  if (!arrastando) return
  visor.mover(evento.clientX - arrastando.x, evento.clientY - arrastando.y)
  arrastando = { x: evento.clientX, y: evento.clientY }
}
function soltar() {
  arrastando = null
}
function rodinha(evento: WheelEvent) {
  if (!evento.ctrlKey) return
  evento.preventDefault()
  if (evento.deltaY < 0) visor.aproximar()
  else visor.afastar()
}
</script>

<template>
  <section class="flex h-full flex-col" aria-label="Documento">
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 p-2 text-sm">
      <BaseButton variante="secundario" aria-label="Diminuir zoom" @click="visor.afastar()"
        >−</BaseButton
      >
      <span aria-live="polite" class="w-12 text-center">{{ visor.zoom.value }}%</span>
      <BaseButton variante="secundario" aria-label="Aumentar zoom" @click="visor.aproximar()"
        >+</BaseButton
      >
      <BaseButton variante="secundario" aria-label="Girar 90 graus" @click="visor.girar()"
        >⟳</BaseButton
      >
      <BaseButton variante="secundario" @click="visor.restaurar()">Ajustar</BaseButton>
      <template v-if="paginas.length > 1">
        <BaseButton
          variante="secundario"
          aria-label="Página anterior"
          :desabilitado="visor.pagina.value <= 1"
          @click="visor.irPara(visor.pagina.value - 1)"
          >‹</BaseButton
        >
        <span>Página {{ visor.pagina.value }} de {{ paginas.length }}</span>
        <BaseButton
          variante="secundario"
          aria-label="Próxima página"
          :desabilitado="visor.pagina.value >= paginas.length"
          @click="visor.irPara(visor.pagina.value + 1)"
          >›</BaseButton
        >
      </template>
    </div>

    <p v-if="paginas.length === 0" class="p-6 text-sm text-slate-600">
      Este arquivo ({{ nomeArquivo }}) não tem imagem para mostrar. Os dados vieram direto do
      arquivo; confira no formulário ao lado.
    </p>
    <p v-else-if="falhaImagem" role="alert" class="p-6 text-sm text-red-700">
      Não foi possível exibir a página. O formulário continua funcionando.
    </p>

    <div
      v-show="paginas.length > 0 && !falhaImagem"
      class="relative flex-1 cursor-grab overflow-hidden bg-slate-100 active:cursor-grabbing"
      @pointerdown="iniciarArraste"
      @pointermove="arrastar"
      @pointerup="soltar"
      @pointercancel="soltar"
      @wheel="rodinha"
    >
      <Transition name="fade" mode="out-in">
        <div
          :key="visor.pagina.value"
          class="relative mx-auto mt-4 w-[90%] origin-center transition-transform"
          :style="{ transform: visor.transformacao.value }"
        >
          <canvas
            ref="canvas"
            class="block w-full shadow"
            :aria-label="`Página ${visor.pagina.value} de ${nomeArquivo}`"
            role="img"
          />
          <svg
            class="absolute inset-0 size-full"
            viewBox="0 0 1 1"
            preserveAspectRatio="none"
            aria-hidden="true"
          >
            <rect
              v-for="r in retangulosDaPagina"
              :key="r.campo"
              :x="r.x"
              :y="r.y"
              :width="r.w"
              :height="r.h"
              class="cursor-pointer"
              :class="
                contexto.campoAtivo.value === r.campo
                  ? 'fill-blue-500/30 stroke-blue-700'
                  : 'fill-amber-300/20 stroke-amber-600'
              "
              stroke-width="0.002"
              :data-campo="r.campo"
              @pointerdown.stop
              @click="contexto.focarCampo(r.campo)"
            />
          </svg>
        </div>
      </Transition>
    </div>
  </section>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.15s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
