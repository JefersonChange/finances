<!--
  O QUE É: um campo do cabeçalho da nota na revisão: o valor editável, de onde veio (selo da fonte)
    e a confiança (bolinha + texto "confiança alta/média/baixa").
  POR QUE EXISTE: [Spec 08 RN-05] a pessoa precisa saber em que campo confiar e qual conferir.
    A confiança é calculada por regras (Spec 07 RN-09), nunca pela opinião do modelo.
  QUEM USA: RevisaoView.
  CONCEITOS:
    - [Vue] defineModel: `v-model` com o valor do campo.
    - [Vue] inject (ContextoRevisao): focar o campo destaca o bbox no visualizador.
    - [Vue] defineExpose: a RevisaoView chama `focar()` ao clicar num destaque do documento.
    - Acessibilidade: a confiança vem em TEXTO (não só cor); o selo e a confiança ficam ligados ao
      input por aria-describedby.
-->
<script setup lang="ts">
import { computed, useId, useTemplateRef } from 'vue'
import { ROTULO_FONTE, type CampoExtraido } from '@/types/documento'
import { injetarContextoRevisao } from './contextoRevisao'

const props = withDefaults(
  defineProps<{
    nome: string
    rotulo: string
    extraido?: CampoExtraido | null
    erro?: string
    inputmode?: 'text' | 'numeric' | 'decimal'
  }>(),
  { extraido: null, erro: undefined, inputmode: 'text' },
)
const valor = defineModel<string | null>({ required: true })

const contexto = injetarContextoRevisao()
const id = useId()
const entrada = useTemplateRef<HTMLInputElement>('entrada')

type Faixa = 'alta' | 'media' | 'baixa'
/** "0.80" → 80 (inteiro; sem float, mesmo critério da CalculadoraConfianca). */
const confianca = computed<number | null>(() => {
  const texto = props.extraido?.confianca
  if (!texto) return null
  const [inteiro = '0', fracao = '0'] = texto.split('.')
  return Number(inteiro) * 100 + Number(fracao.padEnd(2, '0').slice(0, 2))
})
const faixa = computed<Faixa | null>(() => {
  const c = confianca.value
  if (c === null) return null
  return c >= 90 ? 'alta' : c >= 60 ? 'media' : 'baixa'
})
const rotuloFaixa: Record<Faixa, string> = { alta: 'alta', media: 'média', baixa: 'baixa' }
const corFaixa: Record<Faixa, string> = {
  alta: 'bg-green-600',
  media: 'bg-amber-500',
  baixa: 'bg-red-600',
}

const ativo = computed(() => contexto.campoAtivo.value === props.nome)

defineExpose({ focar: () => entrada.value?.focus() })
</script>

<template>
  <div
    class="rounded border p-2"
    :class="ativo ? 'border-blue-500 bg-blue-50' : 'border-slate-200'"
    :data-campo="nome"
  >
    <label :for="id" class="block text-sm font-medium text-slate-800">{{ rotulo }}</label>
    <input
      :id="id"
      ref="entrada"
      v-model="valor"
      type="text"
      :inputmode="inputmode"
      class="mt-1 w-full rounded border px-2 py-1 text-sm focus:outline-2 focus:outline-blue-600"
      :class="erro ? 'border-red-600' : 'border-slate-300'"
      :aria-invalid="erro ? 'true' : undefined"
      :aria-describedby="`${id}-meta${erro ? ` ${id}-erro` : ''}`"
      @focus="contexto.ativar(nome)"
      @blur="contexto.ativar(null)"
    />
    <p :id="`${id}-meta`" class="mt-1 flex items-center gap-2 text-xs text-slate-600">
      <template v-if="extraido">
        <span class="rounded bg-slate-100 px-1.5 py-0.5">{{ ROTULO_FONTE[extraido.fonte] }}</span>
        <span v-if="faixa" class="inline-flex items-center gap-1">
          <span
            class="inline-block size-2 rounded-full"
            :class="corFaixa[faixa]"
            aria-hidden="true"
          />
          confiança {{ rotuloFaixa[faixa] }}
        </span>
      </template>
      <span v-else>preenchido à mão</span>
    </p>
    <p v-if="erro" :id="`${id}-erro`" class="mt-1 text-xs text-red-700">{{ erro }}</p>
  </div>
</template>
