<!--
  O QUE É: bloco cinza pulsante que ocupa o lugar do conteúdo enquanto ele carrega.
  POR QUE EXISTE: [Spec 13 seção 8] estado "carregando" padrão de todas as telas; evita a página
    "pular" quando os dados chegam.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
const props = withDefaults(defineProps<{ largura?: string; altura?: string }>(), {
  largura: '100%',
  altura: '1rem',
})
</script>

<template>
  <span
    aria-hidden="true"
    class="block animate-pulse rounded bg-slate-200"
    :style="{ width: props.largura, height: props.altura }"
  />
</template>
