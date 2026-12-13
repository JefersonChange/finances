<!--
  O QUE É: caixa de seleção com label clicável.
  POR QUE EXISTE: campos "Ativo" dos formulários; o label envolve o input, então clicar no texto
    também marca, e o foco fica visível.
  CONCEITOS: [Vue] defineModel<boolean>.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
const props = defineProps<{ label: string }>()
const marcado = defineModel<boolean>({ default: false })
</script>

<template>
  <label class="inline-flex items-center gap-2 text-sm text-slate-800">
    <input
      v-model="marcado"
      type="checkbox"
      class="size-4 rounded border-slate-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
    />
    {{ props.label }}
  </label>
</template>
