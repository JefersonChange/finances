<!--
  O QUE É: abas acessíveis (padrão WAI-ARIA "tabs"): setas esquerda/direita trocam de aba.
  POR QUE EXISTE: tela de Tipos (abas Custo | Retorno, Spec 03 seção 8) e, na F3, a revisão em
    telas estreitas (Documento | Formulário).
  CONCEITOS:
    - [Vue] Componente genérico: a chave da aba pode ser um tipo literal ('CUSTO' | 'RETORNO').
    - [Vue] defineModel: aba ativa (o pai pode sincronizá-la com a URL).
    - [Vue] Slots dinâmicos: o conteúdo de cada aba vem no slot com o nome da chave.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts" generic="K extends string">
import { nextTick, useId, useTemplateRef } from 'vue'

const props = defineProps<{ abas: { chave: K; rotulo: string }[]; rotulo: string }>()
const ativa = defineModel<K>({ required: true })

const id = useId()
const botoes = useTemplateRef<HTMLButtonElement[]>('botoes')

async function mover(delta: number): Promise<void> {
  const atual = props.abas.findIndex((a) => a.chave === ativa.value)
  const proxima = props.abas[(atual + delta + props.abas.length) % props.abas.length]
  if (proxima) {
    ativa.value = proxima.chave
    await nextTick()
    botoes.value?.[props.abas.indexOf(proxima)]?.focus()
  }
}
</script>

<template>
  <div>
    <div role="tablist" :aria-label="props.rotulo" class="flex gap-1 border-b border-slate-200">
      <button
        v-for="aba in props.abas"
        :id="`${id}-aba-${aba.chave}`"
        ref="botoes"
        :key="aba.chave"
        type="button"
        role="tab"
        :aria-selected="aba.chave === ativa"
        :aria-controls="`${id}-painel-${aba.chave}`"
        :tabindex="aba.chave === ativa ? 0 : -1"
        class="-mb-px border-b-2 px-4 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-blue-600"
        :class="
          aba.chave === ativa
            ? 'border-blue-700 text-blue-800'
            : 'border-transparent text-slate-600 hover:text-slate-900'
        "
        @click="ativa = aba.chave"
        @keydown.right.prevent="mover(1)"
        @keydown.left.prevent="mover(-1)"
      >
        {{ aba.rotulo }}
      </button>
    </div>
    <div
      :id="`${id}-painel-${ativa}`"
      role="tabpanel"
      :aria-labelledby="`${id}-aba-${ativa}`"
      tabindex="0"
      class="pt-4 focus-visible:outline-2 focus-visible:outline-blue-600"
    >
      <slot :name="ativa" />
    </div>
  </div>
</template>
