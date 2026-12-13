<!--
  O QUE É: lista de opções (<select> nativo) com label, erro e grupos opcionais.
  POR QUE EXISTE: [Spec 13 RN-11/RN-12] <select> nativo já é acessível por teclado e leitor de
    tela; o componente só garante o label ligado, o erro anunciado e o visual padrão.
  QUEM USA: filtros das listas, formulário de lançamento (tipo agrupado por direção), RateioEditor.
  CONCEITOS:
    - [Vue] Componente genérico (generic="V"): o valor pode ser number, string ou null, e o
      TypeScript confere que as opções têm o mesmo tipo do v-model.
    - [Vue] defineModel: v-model do valor escolhido.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts" generic="V extends string | number | null">
import { computed, useId } from 'vue'

export interface OpcaoSelect<T> {
  valor: T
  rotulo: string
  grupo?: string
  desabilitada?: boolean
}

const props = withDefaults(
  defineProps<{
    label: string
    opcoes: OpcaoSelect<V>[]
    erro?: string
    obrigatorio?: boolean
    /** Texto da opção vazia (ex.: "Todos"); ausente = sem opção vazia. */
    vazio?: string
    rotuloOculto?: boolean
  }>(),
  { erro: undefined, obrigatorio: false, vazio: undefined, rotuloOculto: false },
)

const valor = defineModel<V | null>({ default: null })
const id = useId()

/** Agrupa por `grupo` mantendo a ordem; opções sem grupo ficam num grupo "" desenhado sem <optgroup>. */
const grupos = computed(() => {
  const mapa = new Map<string, OpcaoSelect<V>[]>()
  for (const opcao of props.opcoes) {
    const chave = opcao.grupo ?? ''
    mapa.set(chave, [...(mapa.get(chave) ?? []), opcao])
  }
  return [...mapa.entries()]
})

/**
 * O <select> nativo só trabalha com texto. Guardamos o índice da opção no `value` e traduzimos
 * de volta, para o v-model receber o valor com o tipo certo (number continua number).
 */
const indiceSelecionado = computed({
  get: () => {
    const i = props.opcoes.findIndex((o) => o.valor === valor.value)
    return i === -1 ? '' : String(i)
  },
  set: (indice: string) => {
    valor.value = indice === '' ? null : (props.opcoes[Number(indice)]?.valor ?? null)
  },
})
</script>

<template>
  <div class="flex flex-col gap-1">
    <label
      :for="id"
      class="text-sm font-medium text-slate-700"
      :class="{ 'sr-only': props.rotuloOculto }"
    >
      {{ props.label }}
      <span v-if="props.obrigatorio" aria-hidden="true" class="text-red-600">*</span>
    </label>
    <select
      :id="id"
      v-model="indiceSelecionado"
      :required="props.obrigatorio"
      :aria-invalid="props.erro ? 'true' : 'false'"
      :aria-describedby="props.erro ? `${id}-erro` : undefined"
      class="rounded-md border bg-white px-3 py-2 text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      :class="props.erro ? 'border-red-600' : 'border-slate-300'"
    >
      <option v-if="props.vazio !== undefined" value="">{{ props.vazio }}</option>
      <template v-for="[grupo, opcoesDoGrupo] in grupos" :key="grupo">
        <optgroup v-if="grupo" :label="grupo">
          <option
            v-for="opcao in opcoesDoGrupo"
            :key="String(opcao.valor)"
            :value="String(props.opcoes.indexOf(opcao))"
            :disabled="opcao.desabilitada"
          >
            {{ opcao.rotulo }}
          </option>
        </optgroup>
        <template v-else>
          <option
            v-for="opcao in opcoesDoGrupo"
            :key="String(opcao.valor)"
            :value="String(props.opcoes.indexOf(opcao))"
            :disabled="opcao.desabilitada"
          >
            {{ opcao.rotulo }}
          </option>
        </template>
      </template>
    </select>
    <p v-if="props.erro" :id="`${id}-erro`" class="text-sm text-red-700">{{ props.erro }}</p>
  </div>
</template>
