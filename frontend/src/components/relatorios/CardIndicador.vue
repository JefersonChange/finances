<!--
  O QUE É: um card do Dashboard (rótulo, valor grande e uma dica opcional).
  POR QUE EXISTE: [Spec 10 seção 8] os 4 cards (Investimento, Retorno, Saldo, ROI) têm o mesmo
    formato; a dica explica o "—" do ROI sem investimento (RN-05).
  QUEM USA: DashboardView.
  CONCEITOS: [Vue] slot nomeado `rodape` para um link ("ver fila") quando o card é de pendência.
-->
<script setup lang="ts">
const props = withDefaults(
  defineProps<{
    rotulo: string
    valor: string
    dica?: string
    tom?: 'neutro' | 'positivo' | 'negativo'
  }>(),
  { dica: undefined, tom: 'neutro' },
)

const cores = { neutro: 'text-slate-900', positivo: 'text-green-800', negativo: 'text-red-700' }
</script>

<template>
  <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
    <h2 class="text-sm font-medium text-slate-600">{{ props.rotulo }}</h2>
    <p class="mt-1 text-2xl font-semibold tabular-nums" :class="cores[props.tom]">
      {{ props.valor }}
    </p>
    <p v-if="props.dica" class="mt-1 text-xs text-slate-500">{{ props.dica }}</p>
    <slot name="rodape" />
  </article>
</template>
