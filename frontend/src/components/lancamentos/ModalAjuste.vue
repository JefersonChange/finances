<!--
  O QUE É: modal "Ajustar" de um lançamento aprovado de MÊS FECHADO: a pessoa informa o valor
    correto e o sistema cria um rascunho AJUSTE com a diferença no mês corrente.
  POR QUE EXISTE: [Spec 04 RN-14] [Invariante I7] mês fechado não muda; a correção é um lançamento
    novo, que também passa pela aprovação humana (I1). [ADR 7]
  QUEM USA: FuncionarioLancamentosView (botão "Ajustar" nas linhas aprovadas de mês fechado).
  CONCEITOS:
    - [Vue] computed: a diferença (final − original) é recalculada a cada tecla, em CENTAVOS
      inteiros (I5). É só uma prévia: quem calcula de verdade é o backend.
    - Diferença zero → o botão fica desabilitado (o backend também recusaria com 409).
  VEJA TAMBÉM: schemas/ajuste.ts, backend/app/Actions/Lancamentos/CriarAjusteLancamento.php.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import MoneyInput from '@/components/base/MoneyInput.vue'
import { paraApiAjuste, schemaAjuste, type DadosAjusteApi } from '@/schemas/ajuste'
import type { Lancamento } from '@/types/lancamento'
import { centavos, decimalParaCentavos, type Centavos } from '@/utils/dinheiro'
import { formatarCentavos, formatarData, formatarMoeda } from '@/utils/formatar'

const props = defineProps<{
  lancamento: Lancamento | null
  enviando?: boolean
  erroApi?: string
}>()
const aberto = defineModel<boolean>('aberto', { default: false })
const emit = defineEmits<{ confirmar: [dados: DadosAjusteApi] }>()

const valorFinal = ref<Centavos | null>(null)
const descricao = ref('')
const erros = ref<Record<string, string>>({})

watch(aberto, (estaAberto) => {
  if (estaAberto && props.lancamento) {
    valorFinal.value = decimalParaCentavos(props.lancamento.valor)
    descricao.value = `Ajuste: ${props.lancamento.descricao}`.slice(0, 255)
    erros.value = {}
  }
})

// [Vue] computed: prévia da diferença em centavos inteiros.
const diferenca = computed<Centavos | null>(() => {
  if (!props.lancamento || valorFinal.value === null) return null
  return centavos(valorFinal.value - decimalParaCentavos(props.lancamento.valor))
})

function confirmar(): void {
  const resultado = schemaAjuste.safeParse({
    valor_final: valorFinal.value,
    descricao: descricao.value,
  })
  if (!resultado.success) {
    erros.value = Object.fromEntries(
      resultado.error.issues.map((i) => [String(i.path[0]), i.message]),
    )
    return
  }
  emit('confirmar', paraApiAjuste(resultado.data))
}
</script>

<template>
  <BaseModal v-model:aberto="aberto" titulo="Ajustar lançamento de mês fechado" tamanho="pequeno">
    <div v-if="props.lancamento" class="flex flex-col gap-4">
      <p class="text-sm text-slate-700">
        O mês de {{ formatarData(props.lancamento.data_competencia) }} está fechado e não muda. O
        ajuste cria um <strong>rascunho</strong> com a diferença no mês corrente, que precisa ser
        aprovado.
      </p>
      <dl class="grid grid-cols-2 gap-2 text-sm">
        <dt class="text-slate-600">Lançamento</dt>
        <dd>{{ props.lancamento.descricao }}</dd>
        <dt class="text-slate-600">Valor aprovado</dt>
        <dd>{{ formatarMoeda(props.lancamento.valor) }}</dd>
      </dl>
      <form id="form-ajuste" class="flex flex-col gap-3" novalidate @submit.prevent="confirmar">
        <MoneyInput
          v-model="valorFinal"
          label="Valor correto"
          obrigatorio
          :erro="erros.valor_final"
        />
        <BaseInput
          v-model.trim="descricao"
          label="Descrição do ajuste"
          obrigatorio
          :erro="erros.descricao"
        />
      </form>
      <p class="text-sm" aria-live="polite" data-teste="diferenca">
        Diferença:
        <strong v-if="diferenca !== null">{{ formatarCentavos(diferenca) }}</strong>
        <span v-if="diferenca === 0" class="text-amber-800"> (igual ao valor aprovado)</span>
      </p>
      <p v-if="props.erroApi" role="alert" class="text-sm text-red-700">{{ props.erroApi }}</p>
    </div>
    <template #rodape>
      <BaseButton variante="secundario" @click="aberto = false">Cancelar</BaseButton>
      <BaseButton
        tipo="submit"
        form="form-ajuste"
        :carregando="props.enviando"
        :desabilitado="diferenca === null || diferenca === 0"
      >
        Criar ajuste
      </BaseButton>
    </template>
  </BaseModal>
</template>
