<!--
  O QUE É: uma notificação curta (sucesso, erro, aviso), com botão de fechar e ação opcional.
  POR QUE EXISTE: [Spec 13 RN-06/RN-12] mensagens como "Sem permissão" ou "Lançamento aprovado".
    A cor nunca é a única informação: cada tipo tem um ícone e um texto escondido para o leitor
    de tela ("Erro:", "Sucesso:").
  QUEM USA: ToastHost.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
export type TipoToast = 'sucesso' | 'erro' | 'aviso' | 'info'

const props = defineProps<{ tipo: TipoToast; mensagem: string; rotuloAcao?: string }>()
const emit = defineEmits<{ fechar: []; acao: [] }>()

const estilos: Record<TipoToast, { classe: string; icone: string; prefixo: string }> = {
  sucesso: {
    classe: 'border-green-600 bg-green-50 text-green-900',
    icone: '✓',
    prefixo: 'Sucesso:',
  },
  erro: { classe: 'border-red-600 bg-red-50 text-red-900', icone: '!', prefixo: 'Erro:' },
  aviso: { classe: 'border-amber-500 bg-amber-50 text-amber-900', icone: '⚠', prefixo: 'Aviso:' },
  info: { classe: 'border-blue-600 bg-blue-50 text-blue-900', icone: 'i', prefixo: 'Informação:' },
}
</script>

<template>
  <div
    class="pointer-events-auto flex w-80 items-start gap-3 rounded-md border-l-4 p-3 shadow-md"
    :class="estilos[props.tipo].classe"
  >
    <span aria-hidden="true" class="font-bold">{{ estilos[props.tipo].icone }}</span>
    <p class="flex-1 text-sm">
      <span class="sr-only">{{ estilos[props.tipo].prefixo }}</span>
      {{ props.mensagem }}
      <button
        v-if="props.rotuloAcao"
        type="button"
        class="ml-1 font-medium underline focus-visible:outline-2 focus-visible:outline-blue-600"
        @click="emit('acao')"
      >
        {{ props.rotuloAcao }}
      </button>
    </p>
    <button
      type="button"
      aria-label="Fechar notificação"
      class="rounded px-1 focus-visible:outline-2 focus-visible:outline-blue-600"
      @click="emit('fechar')"
    >
      ✕
    </button>
  </div>
</template>
