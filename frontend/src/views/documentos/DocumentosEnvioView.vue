<!--
  O QUE É: envio de comprovantes ligado a um lançamento (query ?lancamento=id).
  POR QUE EXISTE: atalho. O caminho principal é Novo lançamento (comprovante primeiro, ADR 11).
  QUEM USA: rota /documentos/enviar?lancamento= (atalho; o caminho principal é o formulário).
  VEJA TAMBÉM: components/lancamentos/AnexosLancamento.vue.
-->
<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import AnexosLancamento from '@/components/lancamentos/AnexosLancamento.vue'

const rota = useRoute()
const lancamentoId = computed(() => {
  const bruto = rota.query.lancamento
  const n = Number(Array.isArray(bruto) ? bruto[0] : bruto)
  return Number.isInteger(n) && n > 0 ? n : null
})
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-2xl font-semibold text-slate-900">Anexar comprovantes</h1>
    <p
      v-if="lancamentoId === null"
      class="rounded border border-amber-200 bg-amber-50 p-3 text-amber-900"
    >
      O comprovante entra primeiro no
      <RouterLink :to="{ name: 'funcionarios' }" class="underline">Funcionários</RouterLink>
      (a extração preenche o formulário). Para anexar mais arquivos a um rascunho já salvo, abra o
      lançamento.
    </p>
    <!-- Lançamento já salvo = já tem tipo (ADR 11): o envio fica liberado. -->
    <AnexosLancamento
      v-else
      :lancamento-id="lancamentoId"
      :somente-leitura="false"
      envio-liberado
    />
  </div>
</template>
