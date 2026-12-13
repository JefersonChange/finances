<!--
  O QUE É: formulário de criar e editar lançamento (rascunho), com o RateioEditor.
  POR QUE EXISTE: [Spec 04 seção 8] lançar um custo ou retorno do funcionário e dividir entre pessoas.
    - [Invariante I5] valor em centavos inteiros (MoneyInput) → texto decimal na API (paraApi).
    - [Invariante I1] "Salvar e aprovar" = DUAS chamadas (criar + aprovar) disparadas pelo clique
      de uma pessoa; o backend grava quem aprovou.
    - Idempotência: um clique duplo em "Salvar" não cria dois lançamentos (idempotency_key).
    - O cadastro começa pelo tipo (custo ou retorno). Depois o comprovante; a extração preenche
      valor, data e descrição. O arquivo fica ao lado para conferência.
  QUEM USA: rotas /funcionarios/:funcionarioId/custos|retornos/novo e …/editar (admin e revisor).
  CONCEITOS:
    - [Vue] useForm com campo lista (rateios) e erros aninhados ("rateios[1].percentual").
    - [Vue] useUnsavedChanges, v-autofocus, useTemplateRef (ver FuncionarioFormView).
  VEJA TAMBÉM: schemas/lancamento.ts, components/lancamentos/RateioEditor.vue.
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
import RateioEditor, { type LinhaRateioForm } from '@/components/lancamentos/RateioEditor.vue'
import StatusLancamentoBadge from '@/components/lancamentos/StatusLancamentoBadge.vue'
import { useUnsavedChanges } from '@/composables/useUnsavedChanges'
import { paraApi, schemaLancamento, type DadosLancamentoForm } from '@/schemas/lancamento'
import { buscarDocumento } from '@/services/api/documentos'
import { aplicarErros422, extrairErros422, mensagemDoErro, statusHttp } from '@/services/api/erros'
import { buscarFuncionario, listarFuncionarios } from '@/services/api/funcionarios'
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
} from '@/utils/rotasFuncionarioLancamento'
import { hojeIso } from '@/utils/formatar'

const props = defineProps<{ funcionarioId: string; direcao: Direcao; id?: string }>()
const router = useRouter()
const tiposStore = useTiposStore()
const notificacoes = useNotificacoesStore()

const idNumerico = computed(() => (props.id ? Number(props.id) : null))
const idFuncionario = computed(() => Number(props.funcionarioId))
const rotas = computed(() => ({ lista: rotaLista(idFuncionario.value, props.direcao) }))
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
    descricao: '',
    // [Spec 04 RN-19] Sugestão: hoje (São Paulo). A emissão do comprovante substitui (ADR 11).
    data_competencia: hojeIso(),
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
    .filter((t) => t.direcao === props.direcao && (t.ativo || t.id === original.value?.tipo.id))
    .map((t) => ({ valor: t.id, rotulo: t.nome })),
)

const nomeFuncionario = ref('')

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
    const [, lista, cadastro] = await Promise.all([
      tiposStore.carregar(),
      listarFuncionarios({ ativo: '1', per_page: 100 }),
      buscarFuncionario(idFuncionario.value),
    ])
    nomeFuncionario.value = cadastro.nome
    funcionarios.value = lista.data.map((f) => ({ id: f.id, nome: f.nome }))
    if (!funcionarios.value.some((f) => f.id === idFuncionario.value)) {
      funcionarios.value.push({ id: cadastro.id, nome: cadastro.nome })
    }

    if (idNumerico.value !== null) {
      const l = await buscarLancamento(idNumerico.value)
      if (l.tipo.direcao !== props.direcao) {
        erroCarga.value = 'Este lançamento não pertence a esta tela (custo ou retorno).'
        return
      }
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
      const primeiroAnexo = l.documentos?.[0]
      if (primeiroAnexo) void mostrarDocumento(primeiroAnexo.id)
    } else if ((rateios.value ?? []).length === 0) {
      void setFieldValue('rateios', [
        { funcionario_id: idFuncionario.value, percentual: '100.00' },
      ])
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
      await router.replace(
        rotaEditar(idFuncionario.value, props.direcao, salvo.id),
      )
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
    // O rascunho foi salvo; só a aprovação falhou (ex.: rateio não soma 100). Fica na edição.
    const campos = extrairErros422(erro)
    notificacoes.erro(
      `Rascunho salvo, mas não aprovado: ${campos ? Object.values(campos).join(' ') : mensagemDoErro(erro, 'erro ao aprovar.')}`,
    )
    if (idNumerico.value === null) {
      await router.replace(
        rotaEditar(idFuncionario.value, props.direcao, salvo.id),
      )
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
        <p class="text-sm text-slate-600">{{ nomeFuncionario }}</p>
      </div>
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

    <aside
      v-if="!carregando && !erroCarga && !somenteLeitura"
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
