<!--
  O QUE É: campo de texto base, com label, mensagem de erro e ligação acessível entre eles.
  POR QUE EXISTE: [Spec 13 RN-11/RN-12] todo campo do sistema tem <label> ligado, foco visível e
    erro anunciado por leitor de tela. Escrever isso uma vez evita esquecer em cada tela.
  QUEM USA: views com formulário (LoginView e, a partir da F2, todas as outras).
  CONCEITOS:
    - [Vue] defineModel: cria a ligação `v-model` do componente em uma linha (prop + evento).
    - [Vue] defineModel com modificadores: `v-model.trim` chega aqui em `modificadores.trim`.
    - [Vue] defineProps com tipos: o TypeScript confere as props de quem usa o componente.
    - [Vue] useId: id único e estável para ligar <label for> e aria-describedby.
    - [Vue] useTemplateRef + defineExpose: o pai chama `campo.focar()` sem mexer no DOM.
  REGRA: componente base não importa store nem service (Spec 13 RN-02); tudo chega por props/model.
  VEJA TAMBÉM: src/components/base/README.md.
-->
<script setup lang="ts">
import { computed, useId, useTemplateRef } from 'vue'

// [Vue] defineProps: as opções do campo; só `label` é obrigatória (todo campo precisa de rótulo).
const props = withDefaults(
  defineProps<{
    label: string
    tipo?: 'text' | 'email' | 'password' | 'search' | 'date' | 'month' | 'number'
    erro?: string
    autocomplete?: string
    obrigatorio?: boolean
    ajuda?: string
    inputmode?: 'text' | 'numeric' | 'decimal'
  }>(),
  {
    tipo: 'text',
    erro: undefined,
    autocomplete: undefined,
    obrigatorio: false,
    ajuda: undefined,
    inputmode: undefined,
  },
)

// [Vue] defineModel + modificadores: `v-model.trim="x"` remove espaços nas pontas ao digitar.
const [valor, modificadores] = defineModel<string, 'trim'>({
  default: '',
  set(novo: string) {
    return modificadores.trim ? novo.trim() : novo
  },
})

const id = useId()
const idErro = computed(() => `${id}-erro`)
const idAjuda = computed(() => `${id}-ajuda`)
// A mensagem de erro e o texto de ajuda são lidos pelo leitor de tela junto com o campo.
const descritoPor = computed(
  () =>
    [props.erro ? idErro.value : null, props.ajuda ? idAjuda.value : null]
      .filter(Boolean)
      .join(' ') || undefined,
)

// [Vue] useTemplateRef: referência ao <input> real, para quem usa o componente poder focar o campo
// (ex.: o primeiro campo com erro depois de um 422).
const campo = useTemplateRef<HTMLInputElement>('campo')
defineExpose({ focar: () => campo.value?.focus() })
</script>

<template>
  <div class="flex flex-col gap-1">
    <label :for="id" class="text-sm font-medium text-slate-700">
      {{ props.label }}
      <span v-if="props.obrigatorio" aria-hidden="true" class="text-red-600">*</span>
    </label>
    <input
      :id="id"
      ref="campo"
      v-model="valor"
      :type="props.tipo"
      :autocomplete="props.autocomplete"
      :required="props.obrigatorio"
      :aria-invalid="props.erro ? 'true' : 'false'"
      :aria-describedby="descritoPor"
      :inputmode="props.inputmode"
      class="rounded-md border px-3 py-2 text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      :class="props.erro ? 'border-red-600' : 'border-slate-300'"
    />
    <p v-if="props.ajuda" :id="idAjuda" class="text-xs text-slate-500">{{ props.ajuda }}</p>
    <p v-if="props.erro" :id="idErro" class="text-sm text-red-700">{{ props.erro }}</p>
  </div>
</template>
