<!--
  O QUE É: página mostrada quando o papel do usuário não permite abrir a rota pedida.
  POR QUE EXISTE: o guard do router manda para cá em vez de mostrar uma tela quebrada (Spec 13, seção 8).
-->
<template>
  <section>
    <h1 class="text-2xl font-semibold text-slate-900">Sem permissão</h1>
    <p class="mt-2 text-slate-600">Seu papel não permite abrir esta página.</p>
    <RouterLink :to="{ name: 'inicio' }" class="mt-4 inline-block text-blue-700 underline">
      Voltar ao início
    </RouterLink>
  </section>
</template>
