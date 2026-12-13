<!--
  O QUE É: modal de cadastro/edição de recorrência (funcionário, tipo, valor, dia, vigência).
  POR QUE EXISTE: [Spec 09 RN-01, seção 8] aba "Cadastro": tabela + modal. Só admin abre.
  QUEM USA: RecorrenciasView.
  CONCEITOS:
    - Validação local com o schema Zod (espelho do SalvarRecorrenciaRequest); o 422 do backend
      (ex.: funcionário inativo) aparece no campo certo.
    - [Spec 09 RN-06] o aviso no rodapé lembra que mudar o valor não altera rascunhos já gerados.
  VEJA TAMBÉM: schemas/recorrencia.ts, services/api/recorrencias.ts.
-->
<script setup lang="ts">
import { ref, watch } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseCheckbox from '@/components/base/BaseCheckbox.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import MoneyInput from '@/components/base/MoneyInput.vue'
import { paraApiRecorrencia, schemaRecorrencia } from '@/schemas/recorrencia'
import { extrairErros422, mensagemDoErro } from '@/services/api/erros'
import { atualizarRecorrencia, criarRecorrencia } from '@/services/api/recorrencias'
import type { Recorrencia } from '@/types/relatorio'
import { decimalParaCentavos, type Centavos } from '@/utils/dinheiro'
import { hojeIso } from '@/utils/formatar'

const props = defineProps<{
  recorrencia: Recorrencia | null
  opcoesFuncionario: OpcaoSelect<number>[]
  opcoesTipo: OpcaoSelect<number>[]
}>()
const aberto = defineModel<boolean>('aberto', { default: false })
const emit = defineEmits<{ salvo: [recorrencia: Recorrencia] }>()

const funcionarioId = ref<number | null>(null)
const tipoId = ref<number | null>(null)
const descricao = ref('')
const valor = ref<Centavos | null>(null)
const dia = ref('5')
const inicio = ref('')
const fim = ref('')
const ativo = ref(true)
const erros = ref<Record<string, string>>({})
const erroGeral = ref('')
const enviando = ref(false)

watch(aberto, (estaAberto) => {
  if (!estaAberto) return
  const r = props.recorrencia
  funcionarioId.value = r?.funcionario.id ?? null
  tipoId.value = r?.tipo.id ?? null
  descricao.value = r?.descricao ?? ''
  valor.value = r ? decimalParaCentavos(r.valor) : null
  dia.value = String(r?.dia_do_mes ?? 5)
  inicio.value = r?.inicio ?? hojeIso()
  fim.value = r?.fim ?? ''
  ativo.value = r?.ativo ?? true
  erros.value = {}
  erroGeral.value = ''
})

async function salvar(): Promise<void> {
  const resultado = schemaRecorrencia.safeParse({
    funcionario_id: funcionarioId.value,
    tipo_id: tipoId.value,
    descricao: descricao.value === '' ? null : descricao.value,
    valor: valor.value,
    dia_do_mes: dia.value === '' ? undefined : Number(dia.value),
    inicio: inicio.value,
    fim: fim.value === '' ? null : fim.value,
    ativo: ativo.value,
  })
  if (!resultado.success) {
    erros.value = Object.fromEntries(
      resultado.error.issues.map((i) => [String(i.path[0]), i.message]),
    )
    return
  }

  enviando.value = true
  erroGeral.value = ''
  try {
    const dados = paraApiRecorrencia(resultado.data)
    const salva = props.recorrencia
      ? await atualizarRecorrencia(props.recorrencia.id, dados)
      : await criarRecorrencia(dados)
    emit('salvo', salva)
    aberto.value = false
  } catch (e) {
    const campos = extrairErros422(e)
    if (campos) erros.value = campos
    else erroGeral.value = mensagemDoErro(e, 'Não foi possível salvar a recorrência.')
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <BaseModal
    v-model:aberto="aberto"
    :titulo="props.recorrencia ? 'Editar recorrência' : 'Nova recorrência'"
  >
    <form
      id="form-recorrencia"
      class="grid gap-3 sm:grid-cols-2"
      novalidate
      @submit.prevent="salvar"
    >
      <BaseSelect
        v-model="funcionarioId"
        label="Funcionário"
        obrigatorio
        vazio="Escolha…"
        :opcoes="props.opcoesFuncionario"
        :erro="erros.funcionario_id"
      />
      <BaseSelect
        v-model="tipoId"
        label="Tipo"
        obrigatorio
        vazio="Escolha…"
        :opcoes="props.opcoesTipo"
        :erro="erros.tipo_id"
      />
      <BaseInput
        v-model.trim="descricao"
        label="Descrição"
        ajuda="Vazio = nome do tipo."
        :erro="erros.descricao"
      />
      <MoneyInput v-model="valor" label="Valor mensal" obrigatorio :erro="erros.valor" />
      <BaseInput
        v-model="dia"
        label="Dia do mês"
        tipo="number"
        inputmode="numeric"
        obrigatorio
        ajuda="31 em fevereiro vira o último dia do mês."
        :erro="erros.dia_do_mes"
      />
      <BaseInput v-model="inicio" label="Início" tipo="date" obrigatorio :erro="erros.inicio" />
      <BaseInput v-model="fim" label="Fim (opcional)" tipo="date" :erro="erros.fim" />
      <div class="flex items-end pb-2">
        <BaseCheckbox v-model="ativo" label="Ativa (gera rascunhos)" />
      </div>
    </form>
    <p class="mt-3 text-xs text-slate-600">
      Mudanças valem só para os próximos meses: rascunhos já gerados não mudam.
    </p>
    <p v-if="erroGeral" role="alert" class="mt-2 text-sm text-red-700">{{ erroGeral }}</p>
    <template #rodape>
      <BaseButton variante="secundario" @click="aberto = false">Cancelar</BaseButton>
      <BaseButton tipo="submit" form="form-recorrencia" :carregando="enviando">Salvar</BaseButton>
    </template>
  </BaseModal>
</template>
