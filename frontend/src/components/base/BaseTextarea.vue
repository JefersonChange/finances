<!--
  O QUE É: campo de texto com várias linhas (descrição, observação, motivo).
  POR QUE EXISTE: mesmas garantias de acessibilidade do BaseInput (label ligado, erro anunciado,
    contador de caracteres quando há limite).
  QUEM USA: formulários de tipo, lançamento e o modal de motivo (rejeitar/desaprovar).
  CONCEITOS: [Vue] defineModel com modificador `.trim` (igual ao BaseInput).
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
import { useId } from 'vue'

const props = withDefaults(
  defineProps<{
    label: string
    erro?: string
    obrigatorio?: boolean
    maximo?: number
    linhas?: number
  }>(),
  { erro: undefined, obrigatorio: false, maximo: undefined, linhas: 3 },
)

const [valor, modificadores] = defineModel<string, 'trim'>({
  default: '',
  set(novo: string) {
    return modificadores.trim ? novo.trim() : novo
  },
})
const id = useId()
</script>

<template>
  <div class="flex flex-col gap-1">
    <label :for="id" class="text-sm font-medium text-slate-700">
      {{ props.label }}
      <span v-if="props.obrigatorio" aria-hidden="true" class="text-red-600">*</span>
    </label>
    <textarea
      :id="id"
      v-model="valor"
      :rows="props.linhas"
      :maxlength="props.maximo"
      :required="props.obrigatorio"
      :aria-invalid="props.erro ? 'true' : 'false'"
      :aria-describedby="props.erro ? `${id}-erro` : undefined"
      class="rounded-md border px-3 py-2 text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      :class="props.erro ? 'border-red-600' : 'border-slate-300'"
    />
    <div class="flex justify-between gap-2 text-sm">
      <p v-if="props.erro" :id="`${id}-erro`" class="text-red-700">{{ props.erro }}</p>
      <span v-if="props.maximo" class="ml-auto text-xs text-slate-500">
        {{ valor.length }}/{{ props.maximo }}
      </span>
    </div>
  </div>
</template>
