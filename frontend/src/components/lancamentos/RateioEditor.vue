<!--
  O QUE É: editor do rateio de um lançamento: linhas "funcionário + percentual", soma ao vivo,
    aviso quando a soma não dá 100%, botão "Dividir igualmente" e prévia do valor de cada parte.
  POR QUE EXISTE: [Spec 04 seção 8, RN-08] [Invariante "rateio soma 100"] a pessoa vê na hora se o
    rateio está certo. O backend continua sendo quem recusa a aprovação se Σ ≠ 100; aqui é ajuda.
  QUEM USA: LancamentoFormView (e, na F3, os itens da revisão de documento).
  CONCEITOS:
    - [Vue] defineModel: `v-model="form.rateios"` liga a lista de linhas inteira.
    - [Vue] computed: soma em centésimos inteiros (sem float, I5) e prévia das partes.
    - [Vue] watch: anuncia "a soma está em X%" numa região aria-live quando muda (não a cada tecla
      sem mudança).
    - [Vue] ref: texto do aviso.
    - Prévia em R$: mesma regra da view partes_rateio (utils/dinheiro.dividirPorPercentual).
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import { dividirPorPercentual, type Centavos } from '@/utils/dinheiro'
import { formatarCentavos } from '@/utils/formatar'
import {
  CEM_POR_CENTO,
  centesimosParaPercentual,
  dividirIgualmente,
  percentualParaCentesimos,
} from '@/utils/percentual'

export interface LinhaRateioForm {
  funcionario_id: number | null
  percentual: string
}

const props = withDefaults(
  defineProps<{
    funcionarios: { id: number; nome: string }[]
    /** Valor do lançamento em centavos, para a prévia de cada parte. */
    valor?: Centavos | null
    /** Erros do formulário no formato do VeeValidate ("rateios[1].percentual"). */
    erros?: Partial<Record<string, string>>
    desabilitado?: boolean
  }>(),
  { valor: null, erros: () => ({}), desabilitado: false },
)

// [Vue] defineModel: a lista de linhas vem do formulário pai.
const linhas = defineModel<LinhaRateioForm[]>({ required: true })

const opcoesFuncionarios = computed<OpcaoSelect<number>[]>(() =>
  props.funcionarios.map((f) => ({ valor: f.id, rotulo: f.nome })),
)

// [Vue] computed: soma exata em centésimos (3333 + 3333 + 3334 = 10000).
const somaCentesimos = computed(() =>
  linhas.value.reduce((soma, l) => soma + (percentualParaCentesimos(l.percentual) ?? 0), 0),
)
const somaOk = computed(() => linhas.value.length > 0 && somaCentesimos.value === CEM_POR_CENTO)
const somaTexto = computed(() => centesimosParaPercentual(somaCentesimos.value).replace('.', ','))

/** Prévia do valor de cada linha (só quando a soma fecha e há valor). */
const previa = computed(() => {
  if (!somaOk.value || props.valor === null) {
    return new Map<number, Centavos>()
  }
  return dividirPorPercentual(
    props.valor,
    linhas.value.map((l, i) => ({
      // A view desempata pelo menor funcionario_id; sem funcionário escolhido, usa a posição.
      chave: l.funcionario_id ?? -1 - i,
      centesimos: percentualParaCentesimos(l.percentual) ?? 0,
    })),
  )
})

function valorDaLinha(linha: LinhaRateioForm, indice: number): string {
  const parte = previa.value.get(linha.funcionario_id ?? -1 - indice)
  return parte === undefined ? '—' : formatarCentavos(parte)
}

// [Vue] ref + watch: aviso lido pelo leitor de tela quando a soma muda.
const aviso = ref('')
watch(
  [somaCentesimos, () => linhas.value.length],
  () => {
    aviso.value =
      linhas.value.length === 0 || somaOk.value
        ? ''
        : `A soma do rateio está em ${somaTexto.value}%. Para aprovar, precisa dar 100%.`
  },
  { immediate: true },
)

const idsUsados = computed(() => new Set(linhas.value.map((l) => l.funcionario_id)))

function adicionar(): void {
  linhas.value = [...linhas.value, { funcionario_id: null, percentual: '' }]
}

function remover(indice: number): void {
  linhas.value = linhas.value.filter((_, i) => i !== indice)
}

function atualizar(indice: number, campo: Partial<LinhaRateioForm>): void {
  linhas.value = linhas.value.map((l, i) => (i === indice ? { ...l, ...campo } : l))
}

function dividir(): void {
  const partes = dividirIgualmente(linhas.value.length)
  linhas.value = linhas.value.map((l, i) => ({ ...l, percentual: partes[i] ?? '0' }))
}

function opcoesDaLinha(linha: LinhaRateioForm): OpcaoSelect<number>[] {
  // Um funcionário aparece uma vez por lançamento (PK do rateio): esconde os já escolhidos.
  return opcoesFuncionarios.value.map((o) => ({
    ...o,
    desabilitada: o.valor !== linha.funcionario_id && idsUsados.value.has(o.valor),
  }))
}
</script>

<template>
  <fieldset class="rounded-lg border border-slate-200 p-4" :disabled="props.desabilitado">
    <legend class="px-1 text-sm font-medium text-slate-700">Rateio entre funcionários</legend>

    <p v-if="linhas.length === 0" class="text-sm text-slate-600">
      Sem rateio. Um rascunho pode ficar assim, mas para aprovar é preciso dividir o valor.
    </p>

    <ul class="flex flex-col gap-3">
      <li
        v-for="(linha, indice) in linhas"
        :key="indice"
        class="grid grid-cols-[minmax(0,1fr)_6rem_6rem_auto] items-start gap-2"
      >
        <BaseSelect
          :model-value="linha.funcionario_id"
          :label="`Funcionário da linha ${indice + 1}`"
          rotulo-oculto
          vazio="Escolha…"
          :opcoes="opcoesDaLinha(linha)"
          :erro="props.erros[`rateios[${indice}].funcionario_id`]"
          @update:model-value="atualizar(indice, { funcionario_id: $event })"
        />
        <div class="flex flex-col gap-1">
          <label :for="`rateio-percentual-${indice}`" class="sr-only">
            Percentual da linha {{ indice + 1 }}
          </label>
          <div class="flex items-center gap-1">
            <input
              :id="`rateio-percentual-${indice}`"
              :value="linha.percentual"
              inputmode="decimal"
              placeholder="0,00"
              class="w-full rounded-md border px-2 py-2 text-right tabular-nums focus-visible:outline-2 focus-visible:outline-blue-600"
              :class="
                props.erros[`rateios[${indice}].percentual`] ? 'border-red-600' : 'border-slate-300'
              "
              :aria-invalid="props.erros[`rateios[${indice}].percentual`] ? 'true' : 'false'"
              :aria-describedby="
                props.erros[`rateios[${indice}].percentual`] ? `rateio-erro-${indice}` : undefined
              "
              @input="
                atualizar(indice, {
                  percentual: ($event.target as HTMLInputElement).value.replace(',', '.'),
                })
              "
            />
            <span aria-hidden="true">%</span>
          </div>
          <p
            v-if="props.erros[`rateios[${indice}].percentual`]"
            :id="`rateio-erro-${indice}`"
            class="text-sm text-red-700"
          >
            {{ props.erros[`rateios[${indice}].percentual`] }}
          </p>
        </div>
        <span
          class="py-2 text-right text-sm text-slate-700 tabular-nums"
          aria-label="Valor da parte"
        >
          {{ valorDaLinha(linha, indice) }}
        </span>
        <button
          type="button"
          class="rounded px-2 py-2 text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-blue-600"
          :aria-label="`Remover linha ${indice + 1}`"
          @click="remover(indice)"
        >
          ✕
        </button>
      </li>
    </ul>

    <div class="mt-3 flex flex-wrap items-center gap-2">
      <BaseButton variante="secundario" @click="adicionar">Adicionar funcionário</BaseButton>
      <BaseButton variante="secundario" :desabilitado="linhas.length === 0" @click="dividir">
        Dividir igualmente
      </BaseButton>
      <span
        v-if="linhas.length > 0"
        class="ml-auto text-sm font-medium"
        :class="somaOk ? 'text-green-800' : 'text-amber-800'"
        data-testid="soma-rateio"
      >
        Soma: {{ somaTexto }}% {{ somaOk ? '✓' : '' }}
      </span>
    </div>
    <p aria-live="polite" class="mt-2 min-h-5 text-sm text-amber-800">{{ aviso }}</p>
    <p v-if="props.erros.rateios" class="text-sm text-red-700">{{ props.erros.rateios }}</p>
  </fieldset>
</template>
