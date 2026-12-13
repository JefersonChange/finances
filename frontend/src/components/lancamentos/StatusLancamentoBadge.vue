<!--
  O QUE É: etiqueta do status do lançamento (Rascunho / Aprovado / Rejeitado).
  POR QUE EXISTE: mesma cor e texto em todas as telas (lista, detalhe, revisão).
-->
<script setup lang="ts">
import BaseBadge, { type CorBadge } from '@/components/base/BaseBadge.vue'
import { ROTULO_STATUS, type StatusLancamento } from '@/types/lancamento'

const props = defineProps<{ status: StatusLancamento }>()
const cores: Record<StatusLancamento, CorBadge> = {
  RASCUNHO: 'amarelo',
  APROVADO: 'verde',
  REJEITADO: 'vermelho',
}
</script>

<template>
  <BaseBadge :cor="cores[props.status]">{{ ROTULO_STATUS[props.status] }}</BaseBadge>
</template>
