<!--
  O QUE É: janela modal acessível.
  POR QUE EXISTE: [Spec 13 RN-12] modal precisa prender o foco (Tab não sai dele), fechar com Esc
    e devolver o foco ao botão que o abriu. Feito uma vez aqui, vale para todos.
  QUEM USA: formulário de tipo, motivo de rejeição, confirmações.
  CONCEITOS:
    - [Vue] Teleport: o modal é desenhado no fim do <body>, fora da árvore da página. Assim nenhum
      `overflow: hidden` ou `z-index` de um pai corta o modal.
    - [Vue] Transition: anima entrada e saída (fade).
    - [Vue] defineModel<boolean>: `v-model:aberto` abre e fecha.
    - [Vue] useTemplateRef: referência ao painel, para achar os elementos focáveis.
    - v-click-outside: clicar no fundo escuro fecha (diretiva própria).
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
import { nextTick, useId, useTemplateRef, watch } from 'vue'
import { vClickOutside } from '@/directives/clickOutside'

const props = withDefaults(
  defineProps<{
    titulo: string
    tamanho?: 'pequeno' | 'medio' | 'grande'
    fecharAoClicarFora?: boolean
  }>(),
  { tamanho: 'medio', fecharAoClicarFora: true },
)
const aberto = defineModel<boolean>('aberto', { default: false })
const emit = defineEmits<{ fechado: [] }>()

const idTitulo = useId()
const painel = useTemplateRef<HTMLElement>('painel')
let focoAnterior: HTMLElement | null = null

const SELETOR_FOCAVEL =
  'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

function focaveis(): HTMLElement[] {
  return [...(painel.value?.querySelectorAll<HTMLElement>(SELETOR_FOCAVEL) ?? [])]
}

watch(aberto, async (estaAberto) => {
  if (estaAberto) {
    focoAnterior = document.activeElement instanceof HTMLElement ? document.activeElement : null
    await nextTick()
    // Foca o primeiro campo; se não houver, o próprio painel (tabindex=-1).
    ;(focaveis()[0] ?? painel.value)?.focus()
  } else {
    focoAnterior?.focus()
    emit('fechado')
  }
})

function fechar(): void {
  aberto.value = false
}

/** Prende o Tab dentro do modal: do último volta ao primeiro, e vice-versa com Shift+Tab. */
function aoTeclar(evento: KeyboardEvent): void {
  if (evento.key === 'Escape') {
    evento.stopPropagation()
    fechar()
    return
  }
  if (evento.key !== 'Tab') {
    return
  }
  const lista = focaveis()
  const primeiro = lista[0]
  const ultimo = lista[lista.length - 1]
  if (!primeiro || !ultimo) {
    evento.preventDefault()
    return
  }
  if (evento.shiftKey && document.activeElement === primeiro) {
    evento.preventDefault()
    ultimo.focus()
  } else if (!evento.shiftKey && document.activeElement === ultimo) {
    evento.preventDefault()
    primeiro.focus()
  }
}

function aoClicarFora(): void {
  if (props.fecharAoClicarFora) {
    fechar()
  }
}

const larguras = { pequeno: 'max-w-md', medio: 'max-w-xl', grande: 'max-w-3xl' } as const
</script>

<template>
  <!-- [Vue] Teleport: renderiza dentro do <body>, fora do layout da página. -->
  <Teleport to="body">
    <Transition
      enter-active-class="transition-opacity duration-150"
      leave-active-class="transition-opacity duration-150"
      enter-from-class="opacity-0"
      leave-to-class="opacity-0"
    >
      <div
        v-if="aberto"
        class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4"
        @keydown="aoTeclar"
      >
        <div
          ref="painel"
          v-click-outside="aoClicarFora"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="idTitulo"
          tabindex="-1"
          class="max-h-[90vh] w-full overflow-y-auto rounded-lg bg-white p-6 shadow-xl focus:outline-none"
          :class="larguras[props.tamanho]"
        >
          <div class="mb-4 flex items-start justify-between gap-4">
            <h2 :id="idTitulo" class="text-lg font-semibold text-slate-900">{{ props.titulo }}</h2>
            <button
              type="button"
              class="rounded p-1 text-slate-500 hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-blue-600"
              aria-label="Fechar"
              @click="fechar"
            >
              ✕
            </button>
          </div>
          <slot />
          <div v-if="$slots.rodape" class="mt-6 flex justify-end gap-2">
            <slot name="rodape" />
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
