<!--
  O QUE É: página inicial depois do login.
  POR QUE EXISTE: na F0 ela só confirma que o login funcionou. Na F5 vira o Dashboard (Spec 10).
  QUEM USA: rota "/" (src/router/index.ts).
-->
<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
</script>

<template>
  <section>
    <h1 class="text-2xl font-semibold text-slate-900">Olá, {{ auth.usuario?.name }}</h1>
    <p class="mt-2 text-slate-600">
      Você entrou no sistema. As telas de funcionários, lançamentos e relatórios chegam nas próximas
      fases.
    </p>
  </section>
</template>
