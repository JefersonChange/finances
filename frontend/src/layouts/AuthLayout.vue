<!--
  O QUE É: moldura das telas de quem ainda não entrou (hoje, só o login).
  POR QUE EXISTE: separa o visual "fora do sistema" (cartão centralizado, sem menu) do AppLayout.
  QUEM USA: rota /login (src/router/index.ts).
  CONCEITOS:
    - [Vue] <RouterView>: lugar onde a rota filha (LoginView) é desenhada.
-->
<template>
  <main class="flex min-h-screen items-center justify-center bg-slate-100 p-4">
    <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow">
      <p class="mb-6 text-center text-sm font-semibold tracking-wide text-blue-800 uppercase">
        Finances
      </p>
      <RouterView />
    </div>
  </main>
</template>
