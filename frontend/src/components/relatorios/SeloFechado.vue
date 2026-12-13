<!--
  O QUE É: selo "Fechado" de um mês, com o hash curto do snapshot e a explicação no tooltip.
  POR QUE EXISTE: [Spec 10 seção 8, RN-13] quem olha o relatório precisa saber que aquele mês não
    muda mais e ter como conferir (o hash completo é a impressão digital do snapshot).
  QUEM USA: RelatoriosView, DashboardView.
  CONCEITOS: acessibilidade: o texto do tooltip também está em `aria-describedby` (o atributo
    `title` sozinho não é lido por todo leitor de tela nem aparece no toque).
-->
<script setup lang="ts">
import { useId } from 'vue'
import BaseBadge from '@/components/base/BaseBadge.vue'

const props = defineProps<{ hash?: string | null }>()
const idDica = useId()
</script>

<template>
  <span class="inline-flex items-center gap-1" :aria-describedby="props.hash ? idDica : undefined">
    <BaseBadge cor="azul">Fechado</BaseBadge>
    <code
      v-if="props.hash"
      class="cursor-help text-xs text-slate-500"
      :title="`Hash SHA-256 do snapshot: ${props.hash}`"
      tabindex="0"
      >{{ props.hash.slice(0, 8) }}</code
    >
    <span v-if="props.hash" :id="idDica" class="sr-only">
      Mês fechado. Os números deste mês não mudam mais. Hash do snapshot {{ props.hash }}: se alguém
      alterar o passado, o hash recalculado deixa de bater.
    </span>
  </span>
</template>
