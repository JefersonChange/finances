<!--
  O QUE É: botão base com variantes e estado "carregando".
  POR QUE EXISTE: [Spec 13 RN-11/RN-12] todo botão tem foco visível e, quando está carregando,
    fica desabilitado e avisa o leitor de tela (aria-busy), o que evita clique duplo em "Salvar".
  QUEM USA: qualquer tela.
  CONCEITOS:
    - [Vue] defineProps com tipos e valores padrão (withDefaults).
    - [Vue] Slot padrão: o texto do botão vem de quem usa: <BaseButton>Entrar</BaseButton>.
    - Os eventos nativos (click) passam direto para o <button> (atributos "fallthrough").
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
const props = withDefaults(
  defineProps<{
    tipo?: 'button' | 'submit'
    variante?: 'primario' | 'secundario' | 'perigo'
    carregando?: boolean
    desabilitado?: boolean
  }>(),
  { tipo: 'button', variante: 'primario', carregando: false, desabilitado: false },
)

const classesPorVariante: Record<NonNullable<typeof props.variante>, string> = {
  primario: 'bg-blue-700 text-white hover:bg-blue-800',
  secundario: 'border border-slate-300 bg-white text-slate-800 hover:bg-slate-50',
  perigo: 'bg-red-700 text-white hover:bg-red-800',
}
</script>

<template>
  <button
    :type="props.tipo"
    :disabled="props.desabilitado || props.carregando"
    :aria-busy="props.carregando ? 'true' : 'false'"
    class="inline-flex items-center justify-center gap-2 rounded-md px-4 py-2 font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 disabled:cursor-not-allowed disabled:opacity-60"
    :class="classesPorVariante[props.variante]"
  >
    <span
      v-if="props.carregando"
      class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
      aria-hidden="true"
    />
    <slot />
  </button>
</template>
