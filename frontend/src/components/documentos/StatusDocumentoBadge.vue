<!--
  O QUE É: etiqueta do status do documento (Recebido, Lendo dados, Aguardando revisão...).
  POR QUE EXISTE: mesma cor e texto na fila, no envio e na revisão. O texto sempre aparece (a cor
    é só ajuda, Spec 13 RN-12).
-->
<script setup lang="ts">
import BaseBadge, { type CorBadge } from '@/components/base/BaseBadge.vue'
import { ROTULO_STATUS_DOCUMENTO, type StatusDocumento } from '@/types/documento'

const props = defineProps<{ status: StatusDocumento }>()
const cores: Record<StatusDocumento, CorBadge> = {
  RECEBIDO: 'cinza',
  NORMALIZANDO: 'azul',
  EXTRAINDO: 'azul',
  AGUARDANDO_REVISAO: 'amarelo',
  APROVADO: 'verde',
  REJEITADO: 'vermelho',
  FALHA: 'vermelho',
}
</script>

<template>
  <BaseBadge :cor="cores[props.status]">{{ ROTULO_STATUS_DOCUMENTO[props.status] }}</BaseBadge>
</template>
