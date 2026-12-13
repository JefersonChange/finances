<!--
  O QUE É: "rede de proteção" em volta das páginas: se um componente filho quebrar ao desenhar,
    mostra uma mensagem com "Tentar de novo" em vez de deixar a tela em branco.
  POR QUE EXISTE: [Spec 13 seção 8] um erro de programação numa tela não pode derrubar o menu e
    o resto do app.
  QUEM USA: AppLayout (em volta do <RouterView>).
  CONCEITOS:
    - [Vue] onErrorCaptured: gancho chamado quando um descendente lança erro. Devolver `false`
      impede o erro de subir mais (o app continua de pé).
    - `chaveReinicio`: trocar a `key` do slot força o Vue a recriar a página do zero.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
import { onErrorCaptured, ref } from 'vue'

const erro = ref<Error | null>(null)
const chaveReinicio = ref(0)

// [Vue] onErrorCaptured: captura erros de render, ganchos e watchers dos filhos.
onErrorCaptured((capturado) => {
  erro.value = capturado instanceof Error ? capturado : new Error(String(capturado))
  // O detalhe técnico vai para o console do navegador (útil para quem desenvolve); a tela mostra
  // só uma mensagem amigável.
  console.error(capturado)
  return false
})

function tentarDeNovo(): void {
  erro.value = null
  chaveReinicio.value++
}
</script>

<template>
  <div v-if="erro" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-6 text-red-900">
    <h2 class="font-semibold">Algo deu errado nesta tela.</h2>
    <p class="mt-1 text-sm">
      Tente de novo. Se o problema continuar, avise quem administra o sistema.
    </p>
    <button
      type="button"
      class="mt-3 rounded-md border border-red-300 bg-white px-3 py-1.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-blue-600"
      @click="tentarDeNovo"
    >
      Tentar de novo
    </button>
  </div>
  <div v-else :key="chaveReinicio" class="contents">
    <slot />
  </div>
</template>
