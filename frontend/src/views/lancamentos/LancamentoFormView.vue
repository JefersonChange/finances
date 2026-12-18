<!--
  O QUE É: formulário de criar e editar lançamento (rascunho) de um item.
  POR QUE EXISTE: [Spec 04 seção 8] lançar um custo ou retorno do item da rota.
    - [Invariante I3] O item vem da rota (somente leitura) e vai como `item_id`; ele não muda
      depois de criado (Spec 04 RN-07). O valor conta inteiro para o item (ADR 12).
    - [Invariante I5] valor em centavos inteiros (MoneyInput) → texto decimal na API (paraApi).
    - [Invariante I1] "Salvar e aprovar" = DUAS chamadas (criar + aprovar) disparadas pelo clique
      de uma pessoa; o backend grava quem aprovou.
    - Idempotência: um clique duplo em "Salvar" não cria dois lançamentos (idempotency_key).
    - O cadastro começa pelo tipo (custo ou retorno). O comprovante é opcional: se vier, a
      extração preenche valor, data e descrição e o arquivo fica ao lado. Sem arquivo, o
      lançamento aparece em Avisos (Spec 04 RN-20).
  QUEM USA: rotas /itens/:itemId/custos|retornos/novo e …/editar (admin e revisor).
  CONCEITOS:
    - [Vue] useForm (VeeValidate) com o schema Zod; erros 422 do backend mapeados nos campos.
    - [Vue] useUnsavedChanges, v-autofocus, useTemplateRef (ver ItemFormView).
  VEJA TAMBÉM: schemas/lancamento.ts, utils/rotasItemLancamento.ts.
-->
<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, provide, ref, useTemplateRef } from 'vue'
import { useRouter } from 'vue-router'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import BaseTextarea from '@/components/base/BaseTextarea.vue'
import MoneyInput from '@/components/base/MoneyInput.vue'
import {
  CHAVE_CONTEXTO_REVISAO,
  type ContextoRevisao,
} from '@/components/documentos/contextoRevisao'
import AnexosLancamento from '@/components/lancamentos/AnexosLancamento.vue'
import StatusLancamentoBadge from '@/components/lancamentos/StatusLancamentoBadge.vue'
import { useUnsavedChanges } from '@/composables/useUnsavedChanges'
import { paraApi, schemaLancamento, type DadosLancamentoForm } from '@/schemas/lancamento'
import { buscarDocumento } from '@/services/api/documentos'
import { aplicarErros422, extrairErros422, mensagemDoErro, statusHttp } from '@/services/api/erros'
import { buscarItem } from '@/services/api/itens'
import {
  aprovarLancamento,
  atualizarLancamento,
  buscarLancamento,
  criarLancamento,
} from '@/services/api/lancamentos'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { useTiposStore } from '@/stores/tipos'
import { STATUS_EM_PROCESSAMENTO, type Documento } from '@/types/documento'
import type { Direcao, Lancamento } from '@/types/lancamento'
import { decimalParaCentavos, type Centavos } from '@/utils/dinheiro'
import {
  rotaEditar,
  rotaLista,
  rotuloEditar,
  rotuloNovo,
  rotuloTipo,
} from '@/utils/rotasItemLancamento'
import { hojeIso } from '@/utils/formatar'

const props = defineProps<{ itemId: string; direcao: Direcao; id?: string }>()
const router = useRouter()
const tiposStore = useTiposStore()
const notificacoes = useNotificacoesStore()

const idNumerico = computed(() => (props.id ? Number(props.id) : null))
const idItem = computed(() => Number(props.itemId))
const rotas = computed(() => ({ lista: rotaLista(idItem.value, props.direcao) }))
const original = ref<Lancamento | null>(null)
const somenteLeitura = computed(
  () => original.value !== null && original.value.status !== 'RASCUNHO',
)

// Uma chave por formulário aberto: reenviar (clique duplo, rede lenta) devolve o mesmo rascunho.
const idempotencyKey = crypto.randomUUID()

const { defineField, errors, handleSubmit, isSubmitting, setErrors, resetForm, setFieldValue, meta } =
  useForm({
  validationSchema: toTypedSchema(schemaLancamento),
  initialValues: {
    // [Invariante I3] O item é o da rota; o formulário não oferece troca.
    item_id: Number(props.itemId),
    descricao: '',
    // [Spec 04 RN-19] Sugestão: hoje (São Paulo). A emissão do comprovante substitui (ADR 11).
    data_competencia: hojeIso(),
    data_pagamento: null,
    observacao: null,
  },
})
const [tipoId] = defineField('tipo_id')
const [descricao] = defineField('descricao')
const [valor] = defineField('valor')
const [dataCompetencia] = defineField('data_competencia')
const [dataPagamento] = defineField('data_pagamento')
const [observacao] = defineField('observacao')

const dataPagamentoTexto = computed({
  get: () => dataPagamento.value ?? '',
  set: (v: string) => (dataPagamento.value = v === '' ? null : v),
})
const observacaoTexto = computed({
  get: () => observacao.value ?? '',
  set: (v: string) => (observacao.value = v === '' ? null : v),
})
const valorCentavos = computed({
  get: () => (valor.value ?? null) as Centavos | null,
  set: (v: Centavos | null) => (valor.value = v ?? undefined),
})

const carregando = ref(true)
const erroCarga = ref('')

const opcoesTipo = computed<OpcaoSelect<number>[]>(() =>
  tiposStore.tipos
    .filter((t) => t.direcao === props.direcao && (t.ativo || t.id === original.value?.tipo.id))
    .map((t) => ({ valor: t.id, rotulo: t.nome })),
)

const nomeItem = ref('')

const anexos = useTemplateRef<{ idsAnexados: () => number[] }>('anexos')
const sugestaoDe = ref<number | null>(null)
const documentoAberto = ref<Documento | null>(null)
const DocumentViewer = defineAsyncComponent(() => import('@/components/documentos/DocumentViewer.vue'))
const campoAtivo = ref<string | null>(null)
const contextoVisor: ContextoRevisao = {
  campoAtivo,
  retangulos: ref({}),
  ativar: (campo) => {
    campoAtivo.value = campo
  },
  focarCampo: () => undefined,
}
provide(CHAVE_CONTEXTO_REVISAO, contextoVisor)

const tipoEscolhido = computed(() => typeof tipoId.value === 'number' && tipoId.value > 0)

let relogioDocumento: ReturnType<typeof setInterval> | null = null
function pararRelogioDocumento(): void {
  if (relogioDocumento !== null) {
    clearInterval(relogioDocumento)
    relogioDocumento = null
  }
}
async function mostrarDocumento(id: number): Promise<void> {
  try {
    documentoAberto.value = await buscarDocumento(id)
  } catch {
    return
  }
  pararRelogioDocumento()
  if (STATUS_EM_PROCESSAMENTO.includes(documentoAberto.value.status)) {
    relogioDocumento = setInterval(() => {
      void buscarDocumento(id)
        .then((d) => {
          documentoAberto.value = d
          if (!STATUS_EM_PROCESSAMENTO.includes(d.status)) pararRelogioDocumento()
        })
        .catch(() => undefined)
    }, 2000)
  }
}
onBeforeUnmount(pararRelogioDocumento)

const { liberar } = useUnsavedChanges(computed(() => meta.value.dirty))

onMounted(async () => {
  try {
    const [, item] = await Promise.all([tiposStore.carregar(), buscarItem(idItem.value)])
    nomeItem.value = item.nome
    if (idNumerico.value === null && !item.ativo) {
      // [Spec 04 RN-08] O backend recusaria (422); avisar antes poupa o preenchimento.
      erroCarga.value = 'Este item está inativo e não aceita lançamentos novos.'
      return
    }

    if (idNumerico.value !== null) {
      const l = await buscarLancamento(idNumerico.value)
      if (l.tipo.direcao !== props.direcao || l.item_id !== idItem.value) {
        erroCarga.value = 'Este lançamento não pertence a esta tela (item, custo ou retorno).'
        return
      }
      original.value = l
      resetForm({
        values: {
          item_id: l.item_id,
          tipo_id: l.tipo.id,
          descricao: l.descricao,
          valor: decimalParaCentavos(l.valor),
          data_competencia: l.data_competencia,
          data_pagamento: l.data_pagamento,
          observacao: l.observacao,
        },
      })
      const primeiroAnexo = l.documentos?.[0]
      if (primeiroAnexo) void mostrarDocumento(primeiroAnexo.id)
    }
  } catch {
    erroCarga.value = 'Não foi possível carregar o formulário.'
  } finally {
    carregando.value = false
  }
})

async function salvarDados(dados: DadosLancamentoForm): Promise<Lancamento> {
  const ids = anexos.value?.idsAnexados() ?? []
  return idNumerico.value === null
    ? criarLancamento(paraApi(dados, idempotencyKey, ids))
    : atualizarLancamento(idNumerico.value, paraApi(dados))
}

function aoExcluirDocumento(id: number): void {
  if (documentoAberto.value?.id === id) {
    documentoAberto.value = null
  }
}

function aplicarSugestao(documento: Documento): void {
  documentoAberto.value = documento
  if (idNumerico.value !== null || sugestaoDe.value !== null) return
  const campos = documento.extracao?.campos
  if (!campos) return
  sugestaoDe.value = documento.id
  const total = campos.valor_total?.valor
  if (total) {
    try {
      void setFieldValue('valor', decimalParaCentavos(total))
    } catch {
      /* valor extraído ilegível: o humano preenche */
    }
  }
  const emitente = campos.emitente_nome?.valor
  const numero = campos.numero?.valor
  if (emitente) {
    void setFieldValue('descricao', numero ? `${emitente} nº ${numero}` : emitente)
  }
  const emissao = campos.data_emissao?.valor
  if (emissao && /^\d{4}-\d{2}-\d{2}/.test(emissao)) {
    void setFieldValue('data_competencia', emissao.slice(0, 10))
  }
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
    const salvo = await salvarDados(dados)
    liberar()
    notificacoes.sucesso('Rascunho salvo.')
    if (idNumerico.value === null) {
      await router.replace(rotaEditar(idItem.value, props.direcao, salvo.id))
    }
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
    await router.push(rotas.value.lista)
  } catch (erro) {
    // O rascunho foi salvo; só a aprovação falhou (ex.: mês fechou no meio). Fica na edição.
    const campos = extrairErros422(erro)
    notificacoes.erro(
      `Rascunho salvo, mas não aprovado: ${campos ? Object.values(campos).join(' ') : mensagemDoErro(erro, 'erro ao aprovar.')}`,
    )
    if (idNumerico.value === null) {
      await router.replace(rotaEditar(idItem.value, props.direcao, salvo.id))
    }
  }
})
</script>

<template>
  <section class="mx-auto grid max-w-6xl gap-6 lg:grid-cols-2">
    <header class="flex flex-wrap items-center gap-3 lg:col-span-2">
      <div class="min-w-0 flex-1">
        <h1 class="text-2xl font-semibold text-slate-900">
          {{ idNumerico === null ? rotuloNovo(direcao) : rotuloEditar(direcao) }}
        </h1>
        <p class="text-sm text-slate-600">
          <span class="sr-only">Item: </span>{{ nomeItem }}
        </p>
      </div>
      <StatusLancamentoBadge v-if="original" :status="original.status" />
    </header>

    <div v-if="carregando" class="flex flex-col gap-3" aria-busy="true">
      <BaseSkeleton v-for="n in 6" :key="n" altura="2.5rem" />
    </div>
    <p v-else-if="erroCarga" role="alert" class="text-red-700">{{ erroCarga }}</p>
    <div v-else-if="somenteLeitura" class="flex flex-col gap-4">
      <p role="status" class="rounded-md bg-amber-50 p-4 text-amber-900">
        Este lançamento não é mais rascunho e não pode ser editado. Um admin pode desaprová-lo
        enquanto o mês estiver aberto. O comprovante ainda pode ser anexado.
      </p>
      <!-- O PATCH continua bloqueado; o anexo é outro endpoint e tira o lançamento de Avisos. -->
      <AnexosLancamento
        :lancamento-id="idNumerico"
        :somente-leitura="false"
        :envio-liberado="true"
        @visualizar="mostrarDocumento"
      />
    </div>

    <form
      v-else
      v-autofocus
      class="flex min-w-0 flex-col gap-4 rounded-lg bg-white p-6 shadow-sm"
      novalidate
      @submit="salvarRascunho"
    >
      <BaseSelect
        v-model="tipoId"
        :label="rotuloTipo(direcao)"
        vazio="Escolha o tipo…"
        obrigatorio
        :opcoes="opcoesTipo"
        :erro="errors.tipo_id"
      />

      <AnexosLancamento
        ref="anexos"
        :lancamento-id="idNumerico"
        :somente-leitura="somenteLeitura"
        :envio-liberado="tipoEscolhido"
        @extraido="aplicarSugestao"
        @visualizar="mostrarDocumento"
        @excluido="aoExcluirDocumento"
      />
      <p class="text-sm text-slate-600">
        O comprovante é opcional. Sem ele, o lançamento aparece em
        <RouterLink :to="{ name: 'avisos' }" class="text-blue-700 underline">Avisos</RouterLink>.
      </p>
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

      <div class="flex flex-wrap justify-end gap-2">
        <BaseButton variante="secundario" @click="router.back()">Cancelar</BaseButton>
        <BaseButton tipo="submit" variante="secundario" :carregando="isSubmitting"
          >Salvar rascunho</BaseButton
        >
        <BaseButton :carregando="isSubmitting" @click="salvarEAprovar">Salvar e aprovar</BaseButton>
      </div>
    </form>

    <aside
      v-if="!carregando && !erroCarga"
      class="min-h-64 min-w-0 rounded-lg border border-slate-200 bg-white p-4"
      aria-label="Comprovante"
    >
      <h2 class="mb-3 text-lg font-semibold text-slate-900">Comprovante</h2>
      <p v-if="!documentoAberto" class="text-sm text-slate-600">
        Depois do anexo, o arquivo aparece aqui enquanto os campos são preenchidos.
      </p>
      <p
        v-else-if="!documentoAberto.paginas_imagens?.length"
        class="text-sm text-slate-600"
      >
        {{ documentoAberto.nome_original }} — preparando a visualização.
      </p>
      <Suspense v-else>
        <DocumentViewer
          :paginas="documentoAberto.paginas_imagens"
          :nome-arquivo="documentoAberto.nome_original"
        />
        <template #fallback>
          <BaseSkeleton altura="16rem" />
        </template>
      </Suspense>
    </aside>
  </section>
</template>
