<!--
  O QUE É: etiqueta pequena de status (Rascunho, Aprovado, Rejeitado, Ativo...).
  POR QUE EXISTE: [Spec 13 RN-12] a cor ajuda, mas o texto sempre aparece: a informação não
    depende de enxergar cores.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
export type CorBadge = 'cinza' | 'verde' | 'vermelho' | 'amarelo' | 'azul'

const props = withDefaults(defineProps<{ cor?: CorBadge }>(), { cor: 'cinza' })

const classes: Record<CorBadge, string> = {
  cinza: 'bg-slate-100 text-slate-700',
  verde: 'bg-green-100 text-green-800',
  vermelho: 'bg-red-100 text-red-800',
  amarelo: 'bg-amber-100 text-amber-900',
  azul: 'bg-blue-100 text-blue-800',
}
</script>

<template>
  <span class="inline-block rounded px-2 py-0.5 text-xs font-medium" :class="classes[props.cor]">
    <slot />
  </span>
</template>
