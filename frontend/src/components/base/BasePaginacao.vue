<!--
  O QUE É: controles "Anterior / Próxima" com o resumo "1–15 de 42".
  POR QUE EXISTE: todas as listas paginadas usam o mesmo controle, acessível por teclado.
  CONCEITOS: [Vue] defineModel<number> para a página atual.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
const props = defineProps<{ ultimaPagina: number; resumo: string }>()
const pagina = defineModel<number>({ required: true })
</script>

<template>
  <nav aria-label="Paginação" class="mt-3 flex items-center justify-between text-sm text-slate-600">
    <span>{{ props.resumo }}</span>
    <div class="flex items-center gap-2">
      <button
        type="button"
        class="rounded border border-slate-300 bg-white px-3 py-1 disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        :disabled="pagina <= 1"
        @click="pagina--"
      >
        Anterior
      </button>
      <span aria-current="page">Página {{ pagina }} de {{ props.ultimaPagina }}</span>
      <button
        type="button"
        class="rounded border border-slate-300 bg-white px-3 py-1 disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        :disabled="pagina >= props.ultimaPagina"
        @click="pagina++"
      >
        Próxima
      </button>
    </div>
  </nav>
</template>
