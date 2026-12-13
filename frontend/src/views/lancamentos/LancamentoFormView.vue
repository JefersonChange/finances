<!--
  O QUE É: formulário de criar e editar lançamento (rascunho), com o RateioEditor.
  POR QUE EXISTE: [Spec 04 seção 8] lançar à mão um gasto ou retorno e dividir entre funcionários.
    - [Invariante I5] valor em centavos inteiros (MoneyInput) → texto decimal na API (paraApi).
    - [Invariante I1] "Salvar e aprovar" = DUAS chamadas (criar + aprovar) disparadas pelo clique
      de uma pessoa; o backend grava quem aprovou.
    - Idempotência: um clique duplo em "Salvar" não cria dois lançamentos (idempotency_key).
  QUEM USA: rotas /lancamentos/novo e /lancamentos/:id/editar (admin e revisor).
  CONCEITOS:
    - [Vue] useForm com campo lista (rateios) e erros aninhados ("rateios[1].percentual").
    - [Vue] useUnsavedChanges, v-autofocus, useTemplateRef (ver FuncionarioFormView).
  VEJA TAMBÉM: schemas/lancamento.ts, components/lancamentos/RateioEditor.vue.
-->
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import BaseTextarea from '@/components/base/BaseTextarea.vue'
import MoneyInput from '@/components/base/MoneyInput.vue'
import RateioEditor, { type LinhaRateioForm } from '@/components/lancamentos/RateioEditor.vue'
import StatusLancamentoBadge from '@/components/lancamentos/StatusLancamentoBadge.vue'
import { useUnsavedChanges } from '@/composables/useUnsavedChanges'
import { paraApi, schemaLancamento, type DadosLancamentoForm } from '@/schemas/lancamento'
import { aplicarErros422, extrairErros422, mensagemDoErro, statusHttp } from '@/services/api/erros'
import { listarFuncionarios } from '@/services/api/funcionarios'
import {
  aprovarLancamento,
  atualizarLancamento,
  buscarLancamento,
  criarLancamento,
} from '@/services/api/lancamentos'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { useTiposStore } from '@/stores/tipos'
import { ROTULO_DIRECAO, type Lancamento } from '@/types/lancamento'
import { decimalParaCentavos, type Centavos } from '@/utils/dinheiro'
import { hojeIso } from '@/utils/formatar'

const props = defineProps<{ id?: string }>()
const router = useRouter()
const tiposStore = useTiposStore()
const notificacoes = useNotificacoesStore()

const idNumerico = computed(() => (props.id ? Number(props.id) : null))
const original = ref<Lancamento | null>(null)
const somenteLeitura = computed(
  () => original.value !== null && original.value.status !== 'RASCUNHO',
)

// Uma chave por formulário aberto: reenviar (clique duplo, rede lenta) devolve o mesmo rascunho.
const idempotencyKey = crypto.randomUUID()

const { defineField, errors, handleSubmit, isSubmitting, setErrors, resetForm, meta } = useForm({
  validationSchema: toTypedSchema(schemaLancamento),
  initialValues: {
    descricao: '',
    data_competencia: hojeIso().slice(0, 8) + '01',
    data_pagamento: null,
    observacao: null,
    rateios: [],
  },
})
const [tipoId] = defineField('tipo_id')
const [descricao] = defineField('descricao')
const [valor] = defineField('valor')
const [dataCompetencia] = defineField('data_competencia')
const [dataPagamento] = defineField('data_pagamento')
const [observacao] = defineField('observacao')
const [rateios] = defineField('rateios')

const dataPagamentoTexto = computed({
  get: () => dataPagamento.value ?? '',
  set: (v: string) => (dataPagamento.value = v === '' ? null : v),
})
const observacaoTexto = computed({
  get: () => observacao.value ?? '',
  set: (v: string) => (observacao.value = v === '' ? null : v),
})
// O RateioEditor aceita linha sem funcionário escolhido (null); o Zod acusa ao salvar.
const linhasRateio = computed({
  get: () => (rateios.value ?? []) as LinhaRateioForm[],
  set: (v: LinhaRateioForm[]) => (rateios.value = v as DadosLancamentoForm['rateios']),
})
const valorCentavos = computed({
  get: () => (valor.value ?? null) as Centavos | null,
  set: (v: Centavos | null) => (valor.value = v ?? undefined),
})

const funcionarios = ref<{ id: number; nome: string }[]>([])
const carregando = ref(true)
const erroCarga = ref('')

const opcoesTipo = computed<OpcaoSelect<number>[]>(() =>
  tiposStore.tipos
    .filter((t) => t.ativo || t.id === original.value?.tipo.id)
    .map((t) => ({ valor: t.id, rotulo: t.nome, grupo: ROTULO_DIRECAO[t.direcao] })),
)

const { liberar } = useUnsavedChanges(computed(() => meta.value.dirty))

onMounted(async () => {
  try {
    const [, lista] = await Promise.all([
      tiposStore.carregar(),
      listarFuncionarios({ ativo: '1', per_page: 100 }),
    ])
    funcionarios.value = lista.data.map((f) => ({ id: f.id, nome: f.nome }))

    if (idNumerico.value !== null) {
      const l = await buscarLancamento(idNumerico.value)
      original.value = l
      // Quem já está no rateio continua na lista, mesmo se tiver sido desativado depois.
      for (const r of l.rateios) {
        if (!funcionarios.value.some((f) => f.id === r.funcionario_id)) {
          funcionarios.value.push({
            id: r.funcionario_id,
            nome: r.funcionario_nome ?? `#${r.funcionario_id}`,
          })
        }
      }
      resetForm({
        values: {
          tipo_id: l.tipo.id,
          descricao: l.descricao,
          valor: decimalParaCentavos(l.valor),
          data_competencia: l.data_competencia,
          data_pagamento: l.data_pagamento,
          observacao: l.observacao,
          rateios: l.rateios.map((r) => ({
            funcionario_id: r.funcionario_id,
            percentual: r.percentual,
          })),
        },
      })
    }
  } catch {
    erroCarga.value = 'Não foi possível carregar o formulário.'
  } finally {
    carregando.value = false
  }
})

async function salvarDados(dados: DadosLancamentoForm): Promise<Lancamento> {
  return idNumerico.value === null
    ? criarLancamento(paraApi(dados, idempotencyKey))
    : atualizarLancamento(idNumerico.value, paraApi(dados))
}

function tratarErro(erro: unknown): void {
  if (aplicarErros422(setErrors, erro)) {
    return
  }
  notificacoes.erro(
    statusHttp(erro) === 409
      ? mensagemDoErro(erro, 'Mês fechado: use Ajustar.')
      : mensagemDoErro(erro, 'Não foi possível salvar.'),
  )
}

const salvarRascunho = handleSubmit(async (dados) => {
  try {
    await salvarDados(dados)
    liberar()
    notificacoes.sucesso('Rascunho salvo.')
    await router.push({ name: 'lancamentos' })
  } catch (erro) {
    tratarErro(erro)
  }
})

const salvarEAprovar = handleSubmit(async (dados) => {
  let salvo: Lancamento
  try {
    salvo = await salvarDados(dados)
  } catch (erro) {
    tratarErro(erro)
    return
  }
  liberar()
  try {
    await aprovarLancamento(salvo.id)
    notificacoes.sucesso('Lançamento salvo e aprovado.')
    await router.push({ name: 'lancamentos' })
  } catch (erro) {
    // O rascunho foi salvo; só a aprovação falhou (ex.: rateio não soma 100). Fica na edição.
    const campos = extrairErros422(erro)
    notificacoes.erro(
      `Rascunho salvo, mas não aprovado: ${campos ? Object.values(campos).join(' ') : mensagemDoErro(erro, 'erro ao aprovar.')}`,
    )
    if (idNumerico.value === null) {
      await router.replace({ name: 'lancamento-editar', params: { id: salvo.id } })
    }
  }
})
</script>

<template>
  <section class="mx-auto flex max-w-3xl flex-col gap-4">
    <header class="flex items-center gap-3">
      <h1 class="text-2xl font-semibold text-slate-900">
        {{ idNumerico === null ? 'Novo lançamento' : 'Editar lançamento' }}
      </h1>
      <StatusLancamentoBadge v-if="original" :status="original.status" />
    </header>

    <div v-if="carregando" class="flex flex-col gap-3" aria-busy="true">
      <BaseSkeleton v-for="n in 6" :key="n" altura="2.5rem" />
    </div>
    <p v-else-if="erroCarga" role="alert" class="text-red-700">{{ erroCarga }}</p>
    <p v-else-if="somenteLeitura" role="status" class="rounded-md bg-amber-50 p-4 text-amber-900">
      Este lançamento não é mais rascunho e não pode ser editado. Um admin pode desaprová-lo
      enquanto o mês estiver aberto.
    </p>

    <form
      v-else
      v-autofocus
      class="flex flex-col gap-4 rounded-lg bg-white p-6 shadow-sm"
      novalidate
      @submit="salvarRascunho"
    >
      <BaseSelect
        v-model="tipoId"
        label="Tipo"
        vazio="Escolha o tipo…"
        obrigatorio
        :opcoes="opcoesTipo"
        :erro="errors.tipo_id"
      />
      <BaseInput v-model="descricao" label="Descrição" obrigatorio :erro="errors.descricao" />
      <div class="grid gap-4 sm:grid-cols-3">
        <MoneyInput v-model="valorCentavos" label="Valor" obrigatorio :erro="errors.valor" />
        <BaseInput
          v-model="dataCompetencia"
          label="Competência"
          tipo="date"
          obrigatorio
          ajuda="Mês a que o valor pertence (usado nos relatórios)."
          :erro="errors.data_competencia"
        />
        <BaseInput
          v-model="dataPagamentoTexto"
          label="Pagamento"
          tipo="date"
          :erro="errors.data_pagamento"
        />
      </div>
      <BaseTextarea
        v-model="observacaoTexto"
        label="Observação"
        :maximo="5000"
        :erro="errors.observacao"
      />

      <RateioEditor
        v-model="linhasRateio"
        :funcionarios="funcionarios"
        :valor="valorCentavos"
        :erros="errors"
      />

      <div class="flex flex-wrap justify-end gap-2">
        <BaseButton variante="secundario" @click="router.back()">Cancelar</BaseButton>
        <BaseButton tipo="submit" variante="secundario" :carregando="isSubmitting"
          >Salvar rascunho</BaseButton
        >
        <BaseButton :carregando="isSubmitting" @click="salvarEAprovar">Salvar e aprovar</BaseButton>
      </div>
    </form>
  </section>
</template>
