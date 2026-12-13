<!--
  O QUE É: campo de dinheiro. Mostra "R$ 1.234,56" e entrega ao pai CENTAVOS INTEIROS.
  POR QUE EXISTE: [Invariante I5] [Spec 13 RN-09] dinheiro nunca é float no front. A pessoa digita
    no formato brasileiro; o v-model guarda `Centavos` (inteiro) e a conversão é feita só por
    utils/dinheiro.ts (sem parseFloat/toFixed, proibidos pelo lint aqui).
  QUEM USA: formulário de lançamento (e, nas próximas fases, revisão de documento e ajuste).
  CONCEITOS:
    - [Vue] defineModel com tipo: `v-model="valorCentavos"` liga um `Centavos | null`.
    - [Vue] watch: quando o pai troca o valor (ex.: carregou da API), o texto do campo acompanha.
    - Texto local × valor do modelo: enquanto a pessoa digita "12,", o texto é inválido; o modelo
      mantém o último valor bom e o campo mostra o erro (Spec 13 seção 9).
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { textoBrParaCentavos, type Centavos } from '@/utils/dinheiro'
import { formatarCentavos } from '@/utils/formatar'

const props = withDefaults(
  defineProps<{
    label: string
    erro?: string
    obrigatorio?: boolean
    permitirNegativo?: boolean
  }>(),
  { erro: undefined, obrigatorio: false, permitirNegativo: false },
)

const valor = defineModel<Centavos | null>({ default: null })

const id = useId()
const texto = ref(valor.value === null ? '' : formatarCentavos(valor.value))
const erroLocal = ref('')

// [Vue] watch: o pai mudou o valor (carregou da API, limpou o formulário) → refaz o texto.
watch(valor, (novo) => {
  if (novo !== textoBrParaCentavos(texto.value)) {
    texto.value = novo === null ? '' : formatarCentavos(novo)
  }
})

function aoDigitar(evento: Event): void {
  texto.value = (evento.target as HTMLInputElement).value
  if (texto.value.trim() === '') {
    erroLocal.value = ''
    valor.value = null
    return
  }
  const lido = textoBrParaCentavos(texto.value)
  if (lido === null || (!props.permitirNegativo && lido < 0)) {
    // Mantém o último valor bom no modelo; só avisa.
    erroLocal.value = 'Valor inválido. Exemplo: 1.234,56'
    return
  }
  erroLocal.value = ''
  valor.value = lido
}

/** Ao sair do campo, mostra o valor já formatado ("1234,5" → "R$ 1.234,50"). */
function aoSair(): void {
  if (valor.value !== null && erroLocal.value === '') {
    texto.value = formatarCentavos(valor.value)
  }
}

const erroExibido = computed(() => erroLocal.value || props.erro)
</script>

<template>
  <div class="flex flex-col gap-1">
    <label :for="id" class="text-sm font-medium text-slate-700">
      {{ props.label }}
      <span v-if="props.obrigatorio" aria-hidden="true" class="text-red-600">*</span>
    </label>
    <input
      :id="id"
      :value="texto"
      type="text"
      inputmode="decimal"
      autocomplete="off"
      placeholder="R$ 0,00"
      :required="props.obrigatorio"
      :aria-invalid="erroExibido ? 'true' : 'false'"
      :aria-describedby="erroExibido ? `${id}-erro` : undefined"
      class="rounded-md border px-3 py-2 text-right text-slate-900 tabular-nums focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      :class="erroExibido ? 'border-red-600' : 'border-slate-300'"
      @input="aoDigitar"
      @blur="aoSair"
    />
    <p v-if="erroExibido" :id="`${id}-erro`" class="text-sm text-red-700">{{ erroExibido }}</p>
  </div>
</template>
