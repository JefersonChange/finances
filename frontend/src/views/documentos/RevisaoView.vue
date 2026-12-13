<!--
  O QUE É: revisão lado a lado: o documento à esquerda e o formulário à direita; a pessoa confere,
    corrige, monta os lançamentos e aprova (ou rejeita).
  POR QUE EXISTE: [Spec 08] [Invariante I1] o único caminho de um documento virar lançamento
    APROVADO é o clique de uma pessoa aqui. O texto lido do documento é só sugestão (dado, nunca
    instrução): nada nesta tela age sozinho a partir dele.
  QUEM USA: rota /documentos/:id/revisao (admin e revisor).
  CONCEITOS:
    - [Vue] defineAsyncComponent + Suspense: o visualizador (o pedaço mais pesado) só é baixado
      quando a tela abre; enquanto carrega, o #fallback mostra um skeleton.
    - [Vue] provide (ContextoRevisao): campo em foco ↔ retângulo destacado no documento.
    - [Vue] v-shortcut e useKeyboardShortcuts: Ctrl+Enter aprova, Alt+↑/↓ anda entre os campos.
    - [Vue] onBeforeRouteLeave (useUnsavedChanges): pergunta antes de sair com alterações.
    - Marca "fulano está revisando" (RN-01 a RN-03): iniciar ao abrir, batimento a cada 5 min,
      liberar ao sair. Não bloqueia: quem protege é a `version` (409).
    - 409 ao salvar/aprovar: o que a pessoa digitou fica numa cópia; depois de recarregar, o botão
      "Restaurar o que eu digitei" devolve tudo para o formulário.
  VEJA TAMBÉM: docs/specs/08-revisao-lado-a-lado.md, composables/useRevisaoForm.ts.
-->
<script setup lang="ts">
import {
  computed,
  defineAsyncComponent,
  onBeforeUnmount,
  onMounted,
  provide,
  ref,
  useTemplateRef,
  watch,
} from 'vue'
import { useRouter } from 'vue-router'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import MoneyInput from '@/components/base/MoneyInput.vue'
import ExtractionField from '@/components/documentos/ExtractionField.vue'
import StatusDocumentoBadge from '@/components/documentos/StatusDocumentoBadge.vue'
import {
  CHAVE_CONTEXTO_REVISAO,
  type ContextoRevisao,
} from '@/components/documentos/contextoRevisao'
import ModalMotivo from '@/components/lancamentos/ModalMotivo.vue'
import RateioEditor from '@/components/lancamentos/RateioEditor.vue'
import { useExtractionStatus } from '@/composables/useExtractionStatus'
import { useKeyboardShortcuts } from '@/composables/useKeyboardShortcuts'
import { IGNORADO, useRevisaoForm, type ModoRevisao } from '@/composables/useRevisaoForm'
import { useUnsavedChanges } from '@/composables/useUnsavedChanges'
import {
  aprovarRevisao,
  batimentoRevisao,
  buscarDocumento,
  iniciarRevisao,
  liberarRevisao,
  rejeitarRevisao,
  salvarRevisao,
} from '@/services/api/documentos'
import { corpoDoErro, extrairErros422, mensagemDoErro, statusHttp } from '@/services/api/erros'
import { listarFuncionarios } from '@/services/api/funcionarios'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { useTiposStore } from '@/stores/tipos'
import { STATUS_EM_PROCESSAMENTO, type BBox, type Documento } from '@/types/documento'
import { ROTULO_DIRECAO } from '@/types/lancamento'
import { formatarCentavos, formatarDataHora } from '@/utils/formatar'

// [Vue] defineAsyncComponent: ver comentário no topo.
const DocumentViewer = defineAsyncComponent(
  () => import('@/components/documentos/DocumentViewer.vue'),
)

const props = defineProps<{ id: string }>()
const router = useRouter()
const notificacoes = useNotificacoesStore()
const tiposStore = useTiposStore()
const form = useRevisaoForm()

const documento = ref<Documento | null>(null)
const carregando = ref(true)
const erroCarga = ref<string | null>(null)
const outroRevisor = ref<{ nome: string; desde: string } | null>(null)
const funcionarios = ref<{ id: number; nome: string }[]>([])
const enviando = ref(false)
const sujo = ref(false)
const copiaLocal = ref<unknown>(null)
const conflito = ref<{ alteradoPor: string | null } | null>(null)
const confirmarAvisos = ref(false)
const rejeitando = ref(false)
const erroRejeicao = ref('')
const ajudaAberta = ref(false)
const aba = ref<'documento' | 'formulario'>('formulario')

const idNumero = computed(() => Number(props.id))
const emProcessamento = computed(
  () => !!documento.value && STATUS_EM_PROCESSAMENTO.includes(documento.value.status),
)
const revisavel = computed(
  () => documento.value?.status === 'AGUARDANDO_REVISAO' || documento.value?.status === 'FALHA',
)
const avisos = computed(() => documento.value?.extracao?.avisos ?? [])

// ---- Contexto compartilhado com o visualizador ----
const campoAtivo = ref<string | null>(null)
const formulario = useTemplateRef<HTMLElement>('formulario')
const retangulos = computed<Record<string, BBox>>(() => {
  const saida: Record<string, BBox> = {}
  const extracao = documento.value?.extracao
  for (const [nome, campo] of Object.entries(extracao?.campos ?? {})) {
    if (campo.bbox) saida[nome] = campo.bbox
  }
  extracao?.itens.forEach((item, i) => {
    if (item.valor_total?.bbox) saida[`itens.${i}.valor_total`] = item.valor_total.bbox
  })
  return saida
})
const contexto: ContextoRevisao = {
  campoAtivo,
  retangulos,
  ativar: (campo) => (campoAtivo.value = campo),
  focarCampo: (campo) => {
    aba.value = 'formulario'
    formulario.value?.querySelector<HTMLElement>(`[data-campo="${campo}"] input`)?.focus()
  },
}
// [Vue] provide: ver contextoRevisao.ts.
provide(CHAVE_CONTEXTO_REVISAO, contexto)

// ---- Cabeçalho: o total é digitado como texto BR e guardado em centavos ----
const totalTexto = computed<string | null>({
  get: () =>
    form.cabecalho.valor_total === null
      ? null
      : formatarCentavos(form.cabecalho.valor_total).replace(/^R\$\s?/, ''),
  set: (texto) => {
    const limpo = (texto ?? '').replace(/[^\d,.-]/g, '')
    const [inteiro = '', fracao = ''] = limpo.replace(/\./g, '').split(',')
    const n = Number(`${inteiro || '0'}${fracao.padEnd(2, '0').slice(0, 2)}`)
    form.cabecalho.valor_total = Number.isSafeInteger(n) && n > 0 ? (n as never) : null
  },
})

const opcoesTipo = computed<OpcaoSelect<number>[]>(() =>
  tiposStore.tipos
    .filter((t) => t.ativo)
    .map((t) => ({ valor: t.id, rotulo: t.nome, grupo: ROTULO_DIRECAO[t.direcao] })),
)
const opcoesModo: OpcaoSelect<ModoRevisao>[] = [
  { valor: 'nota', rotulo: 'Um lançamento para a nota inteira' },
  { valor: 'item', rotulo: 'Um lançamento por item' },
  { valor: 'agrupado', rotulo: 'Agrupar itens em lançamentos' },
]
const opcoesDestino = computed<OpcaoSelect<number | typeof IGNORADO>[]>(() => [
  ...form.lancamentos.value.map((l, i) => ({ valor: i, rotulo: `Lançamento ${i + 1}` })),
  { valor: IGNORADO, rotulo: 'Ignorar (não lançar)' },
])

// ---- Carga, marca de revisão e polling ----
let batimento: ReturnType<typeof setInterval> | null = null

async function carregar(assumir = false) {
  carregando.value = true
  erroCarga.value = null
  try {
    const resposta = await iniciarRevisao(idNumero.value, assumir)
    aplicarDocumento(resposta.documento)
    outroRevisor.value = resposta.outro_revisor
    if (!batimento) {
      batimento = setInterval(
        () => void batimentoRevisao(idNumero.value).catch(() => undefined),
        5 * 60 * 1000,
      )
    }
  } catch (e) {
    if (statusHttp(e) === 409) {
      // Ainda processando ou já finalizado: mostra o documento sem marca de revisão.
      try {
        aplicarDocumento(await buscarDocumento(idNumero.value))
      } catch (e2) {
        erroCarga.value = mensagemDoErro(e2, 'Não foi possível carregar o documento.')
      }
    } else {
      erroCarga.value = mensagemDoErro(e, 'Não foi possível carregar o documento.')
    }
  } finally {
    carregando.value = false
  }
}

function aplicarDocumento(doc: Documento) {
  documento.value = doc
  const rascunho = doc.extracao?.revisao?.dados
  if (!rascunho || !form.restaurar(rascunho)) {
    form.preencher(doc.extracao)
  }
  sujo.value = false
}

const idsEmProcessamento = computed(() =>
  emProcessamento.value && documento.value ? [documento.value.id] : [],
)
const { falhou: pollingFalhou } = useExtractionStatus(idsEmProcessamento, (s) => {
  if (!STATUS_EM_PROCESSAMENTO.includes(s.status)) void carregar()
})

onMounted(() => {
  void carregar()
  void tiposStore.carregar().catch(() => undefined)
  void listarFuncionarios({ ativo: '1', per_page: 100 })
    .then((lista) => (funcionarios.value = lista.data.map((f) => ({ id: f.id, nome: f.nome }))))
    .catch(() => undefined)
})
onBeforeUnmount(() => {
  if (batimento) clearInterval(batimento)
  if (revisavel.value) void liberarRevisao(idNumero.value).catch(() => undefined)
})

watch(
  () => [form.cabecalho, form.itens.value, form.lancamentos.value, form.modo.value],
  () => {
    if (!carregando.value) sujo.value = true
  },
  { deep: true },
)
const { liberar } = useUnsavedChanges(sujo)

// ---- Ações ----
function tratarConflito(e: unknown): boolean {
  if (statusHttp(e) !== 409) return false
  const corpo = corpoDoErro<{ version_atual: number; alterado_por: string | null }>(e)
  if (corpo?.version_atual === undefined) return false
  copiaLocal.value = form.serializar()
  conflito.value = { alteradoPor: corpo.alterado_por ?? null }
  return true
}

async function recarregarAposConflito() {
  conflito.value = null
  await carregar()
}

function restaurarCopia() {
  if (form.restaurar(copiaLocal.value)) {
    copiaLocal.value = null
    sujo.value = true
    notificacoes.sucesso('O que você digitou voltou para o formulário. Confira e salve de novo.')
  }
}

async function salvarRascunho() {
  if (!documento.value) return
  enviando.value = true
  try {
    const version = await salvarRevisao(documento.value.id, documento.value.version, {
      ...form.serializar(),
    })
    documento.value = { ...documento.value, version }
    sujo.value = false
    notificacoes.sucesso('Rascunho salvo.')
  } catch (e) {
    if (!tratarConflito(e))
      notificacoes.erro(mensagemDoErro(e, 'Não foi possível salvar o rascunho.'))
  } finally {
    enviando.value = false
  }
}

function pedirAprovacao() {
  if (!documento.value) return
  if (!form.montar(documento.value.version)) {
    notificacoes.erro('Confira os campos destacados.')
    return
  }
  if (avisos.value.length > 0) {
    confirmarAvisos.value = true
    return
  }
  void aprovar()
}

async function aprovar() {
  confirmarAvisos.value = false
  const doc = documento.value
  const corpo = doc ? form.montar(doc.version) : null
  if (!doc || !corpo) return
  enviando.value = true
  try {
    const resposta = await aprovarRevisao(doc.id, corpo)
    liberar()
    sujo.value = false
    notificacoes.sucesso(
      resposta.lancamentos.length === 1
        ? 'Documento aprovado: 1 lançamento criado.'
        : `Documento aprovado: ${resposta.lancamentos.length} lançamentos criados.`,
    )
    await router.push({ name: 'documentos' })
  } catch (e) {
    if (tratarConflito(e)) return
    const campos = extrairErros422(e)
    if (campos) {
      form.erros.value = campos
      notificacoes.erro('Confira os campos destacados.')
    } else {
      notificacoes.erro(mensagemDoErro(e, 'Não foi possível aprovar.'))
    }
  } finally {
    enviando.value = false
  }
}

async function rejeitar(motivo: string) {
  if (!documento.value) return
  rejeitando.value = true
  erroRejeicao.value = ''
  try {
    await rejeitarRevisao(documento.value.id, documento.value.version, motivo)
    liberar()
    notificacoes.sucesso('Documento rejeitado.')
    await router.push({ name: 'documentos' })
  } catch (e) {
    if (tratarConflito(e)) return
    erroRejeicao.value = mensagemDoErro(e, 'Não foi possível rejeitar.')
  } finally {
    rejeitando.value = false
  }
}
const modalRejeitar = ref(false)

// ---- Atalhos ----
function andarEntreCampos(passo: number) {
  const campos = [...(formulario.value?.querySelectorAll<HTMLElement>('[data-campo] input') ?? [])]
  const atual = campos.findIndex((c) => c === document.activeElement)
  campos[(atual + passo + campos.length) % campos.length]?.focus()
}
const { atalhos } = useKeyboardShortcuts([
  { combinacao: 'alt+arrowdown', descricao: 'Próximo campo', acao: () => andarEntreCampos(1) },
  { combinacao: 'alt+arrowup', descricao: 'Campo anterior', acao: () => andarEntreCampos(-1) },
])
const listaAtalhos = [
  { teclas: 'Ctrl + Enter', descricao: 'Aprovar (pede confirmação se houver aviso)' },
  ...atalhos.map((a) => ({
    teclas: a.combinacao === 'alt+arrowdown' ? 'Alt + ↓' : 'Alt + ↑',
    descricao: a.descricao,
  })),
  { teclas: 'Esc', descricao: 'Fechar a janela aberta' },
]

function erroDo(caminho: string): string | undefined {
  return form.erros.value[caminho]
}
</script>

<template>
  <div class="flex h-full flex-col gap-3">
    <header class="flex flex-wrap items-center gap-3">
      <h1 class="text-2xl font-semibold text-slate-900">Revisão do documento</h1>
      <StatusDocumentoBadge v-if="documento" :status="documento.status" />
      <span v-if="documento" class="text-sm text-slate-600">{{ documento.nome_original }}</span>
      <BaseButton
        variante="secundario"
        class="ml-auto"
        aria-haspopup="dialog"
        @click="ajudaAberta = true"
      >
        <span aria-hidden="true">?</span><span class="sr-only">Atalhos de teclado</span>
      </BaseButton>
    </header>

    <!-- Estados gerais -->
    <div v-if="carregando && !documento" class="grid gap-4 lg:grid-cols-2" aria-busy="true">
      <BaseSkeleton altura="24rem" />
      <div class="space-y-3">
        <BaseSkeleton v-for="n in 6" :key="n" altura="2.5rem" />
      </div>
    </div>
    <p
      v-else-if="erroCarga"
      role="alert"
      class="rounded border border-red-200 bg-red-50 p-3 text-red-800"
    >
      {{ erroCarga }}
      <BaseButton variante="secundario" class="ml-2" @click="carregar()">Tentar de novo</BaseButton>
    </p>

    <template v-else-if="documento">
      <p
        v-if="emProcessamento"
        role="status"
        class="rounded border border-blue-200 bg-blue-50 p-3 text-blue-900"
      >
        O documento ainda está sendo processado. Esta tela atualiza sozinha quando terminar.
        <span v-if="pollingFalhou" class="block text-sm"
          >Sem conexão no momento; tentando de novo…</span
        >
      </p>
      <p
        v-else-if="!revisavel"
        role="status"
        class="rounded border border-slate-200 bg-slate-50 p-3 text-slate-800"
      >
        Este documento não está mais em revisão.
        <span v-if="documento.motivo_rejeicao"
          >Motivo da rejeição: {{ documento.motivo_rejeicao }}</span
        >
      </p>
      <p
        v-if="documento.status === 'FALHA'"
        role="alert"
        class="rounded border border-red-200 bg-red-50 p-3 text-red-800"
      >
        Extração falhou ({{ documento.erro?.mensagem ?? 'erro desconhecido' }}): preencha
        manualmente.
      </p>
      <div
        v-if="outroRevisor"
        role="alert"
        class="flex flex-wrap items-center gap-2 rounded border border-amber-300 bg-amber-50 p-3 text-amber-900"
      >
        {{ outroRevisor.nome }} está revisando este documento desde
        {{ formatarDataHora(outroRevisor.desde) }}.
        <BaseButton variante="secundario" @click="carregar(true)">Assumir a revisão</BaseButton>
      </div>
      <ul
        v-if="avisos.length"
        class="rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"
      >
        <li v-for="a in avisos" :key="a.codigo + a.detalhe">⚠ {{ a.detalhe }}</li>
      </ul>
      <p v-if="copiaLocal" class="flex items-center gap-2 text-sm">
        Há uma cópia do que você digitou antes do conflito.
        <BaseButton variante="secundario" @click="restaurarCopia"
          >Restaurar o que eu digitei</BaseButton
        >
      </p>

      <!-- Abas só em telas estreitas (< 1024 px) -->
      <div
        role="tablist"
        aria-label="Partes da revisão"
        class="flex gap-1 border-b border-slate-200 lg:hidden"
      >
        <button
          v-for="opcao in ['documento', 'formulario'] as const"
          :id="`aba-${opcao}`"
          :key="opcao"
          type="button"
          role="tab"
          :aria-selected="aba === opcao"
          :aria-controls="`painel-${opcao}`"
          :tabindex="aba === opcao ? 0 : -1"
          class="-mb-px border-b-2 px-4 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-blue-600"
          :class="
            aba === opcao ? 'border-blue-700 text-blue-800' : 'border-transparent text-slate-600'
          "
          @click="aba = opcao"
          @keydown.right.left.prevent="aba = aba === 'documento' ? 'formulario' : 'documento'"
        >
          {{ opcao === 'documento' ? 'Documento' : 'Formulário' }}
        </button>
      </div>

      <div class="grid min-h-0 flex-1 gap-4 lg:grid-cols-2">
        <div
          id="painel-documento"
          role="tabpanel"
          aria-labelledby="aba-documento"
          class="min-h-[24rem] rounded border border-slate-200 bg-white lg:block"
          :class="aba === 'documento' ? 'block' : 'hidden'"
        >
          <Suspense>
            <DocumentViewer
              :paginas="documento.paginas_imagens ?? []"
              :nome-arquivo="documento.nome_original"
            />
            <template #fallback>
              <BaseSkeleton altura="24rem" />
            </template>
          </Suspense>
        </div>

        <form
          id="painel-formulario"
          ref="formulario"
          role="tabpanel"
          aria-labelledby="aba-formulario"
          class="space-y-4 overflow-y-auto lg:block"
          :class="aba === 'formulario' ? 'block' : 'hidden'"
          novalidate
          @submit.prevent="pedirAprovacao"
        >
          <fieldset :disabled="!revisavel || enviando" class="space-y-4">
            <section aria-labelledby="titulo-cabecalho" class="grid gap-2 sm:grid-cols-2">
              <h2 id="titulo-cabecalho" class="text-lg font-semibold sm:col-span-2">
                Dados da nota
              </h2>
              <ExtractionField
                v-model="totalTexto"
                nome="valor_total"
                rotulo="Valor total (R$)"
                inputmode="decimal"
                :extraido="documento.extracao?.campos.valor_total"
                :erro="erroDo('campos.valor_total')"
              />
              <ExtractionField
                v-model="form.cabecalho.emitente_cnpj"
                nome="emitente_cnpj"
                rotulo="CNPJ do emitente"
                :extraido="documento.extracao?.campos.emitente_cnpj"
                :erro="erroDo('campos.emitente_cnpj')"
              />
              <ExtractionField
                v-model="form.cabecalho.emitente_nome"
                nome="emitente_nome"
                rotulo="Emitente"
                :extraido="documento.extracao?.campos.emitente_nome"
              />
              <ExtractionField
                v-model="form.cabecalho.data_emissao"
                nome="data_emissao"
                rotulo="Data de emissão (AAAA-MM-DD)"
                :extraido="documento.extracao?.campos.data_emissao"
              />
              <ExtractionField
                v-model="form.cabecalho.numero"
                nome="numero"
                rotulo="Número"
                :extraido="documento.extracao?.campos.numero"
              />
            </section>

            <BaseSelect
              :model-value="form.modo.value"
              label="Como lançar"
              :opcoes="opcoesModo"
              @update:model-value="(m) => m && form.trocarModo(m)"
            />

            <section
              v-if="form.itens.value.length && form.modo.value !== 'nota'"
              aria-labelledby="titulo-itens"
            >
              <h2 id="titulo-itens" class="mb-2 text-lg font-semibold">Itens da nota</h2>
              <table class="w-full text-sm">
                <thead>
                  <tr class="text-left text-slate-600">
                    <th class="py-1">Descrição</th>
                    <th class="py-1">Valor</th>
                    <th class="py-1">Destino</th>
                  </tr>
                </thead>
                <tbody>
                  <!-- [Vue] v-memo: nota de 200 itens só redesenha a linha que mudou. -->
                  <tr
                    v-for="(item, i) in form.itens.value"
                    :key="i"
                    v-memo="[
                      item.valor,
                      item.destino,
                      item.motivo,
                      item.descricao,
                      form.lancamentos.value.length,
                      form.erros.value,
                    ]"
                    class="align-top"
                    :data-campo="`itens.${i}.valor_total`"
                  >
                    <td class="py-1 pr-2">{{ item.descricao }}</td>
                    <td class="w-36 py-1 pr-2">
                      <MoneyInput v-model="item.valor" :label="`Valor do item ${i + 1}`" />
                    </td>
                    <td class="py-1">
                      <BaseSelect
                        v-model="item.destino"
                        :label="`Destino do item ${i + 1}`"
                        rotulo-oculto
                        :opcoes="
                          form.modo.value === 'item'
                            ? opcoesDestino.filter((o) => o.valor === i || o.valor === IGNORADO)
                            : opcoesDestino
                        "
                      />
                      <BaseInput
                        v-if="item.destino === IGNORADO"
                        v-model="item.motivo"
                        :label="`Motivo para ignorar o item ${i + 1}`"
                        :erro="
                          erroDo(
                            `ignorados.${form.ignorados.value.findIndex((g) => g.indice === i)}.motivo`,
                          )
                        "
                      />
                    </td>
                  </tr>
                </tbody>
              </table>
              <p
                v-if="
                  erroDo(`itens.0`) ||
                  Object.keys(form.erros.value).some((k) => k.startsWith('itens.'))
                "
                class="text-sm text-red-700"
              >
                {{ Object.entries(form.erros.value).find(([k]) => k.startsWith('itens.'))?.[1] }}
              </p>
            </section>

            <section aria-labelledby="titulo-lancamentos" class="space-y-3">
              <h2 id="titulo-lancamentos" class="text-lg font-semibold">Lançamentos</h2>
              <article
                v-for="(lancamento, i) in form.lancamentos.value"
                :key="i"
                class="space-y-2 rounded border border-slate-200 p-3"
                :aria-label="`Lançamento ${i + 1}`"
              >
                <div class="flex items-center justify-between">
                  <h3 class="font-medium">Lançamento {{ i + 1 }}</h3>
                  <BaseButton
                    v-if="form.modo.value === 'agrupado' && form.lancamentos.value.length > 1"
                    variante="secundario"
                    @click="form.removerGrupo(i)"
                    >Remover</BaseButton
                  >
                </div>
                <BaseSelect
                  v-model="lancamento.tipo_id"
                  label="Tipo"
                  obrigatorio
                  vazio="Escolha…"
                  :opcoes="opcoesTipo"
                  :erro="erroDo(`lancamentos.${i}.tipo_id`)"
                />
                <BaseInput
                  v-model="lancamento.descricao"
                  label="Descrição"
                  obrigatorio
                  :erro="erroDo(`lancamentos.${i}.descricao`)"
                />
                <MoneyInput
                  v-if="form.modo.value === 'nota'"
                  v-model="lancamento.valor"
                  label="Valor"
                  obrigatorio
                  :erro="erroDo(`lancamentos.${i}.valor`)"
                />
                <p v-else class="text-sm">
                  Valor (soma dos itens):
                  <strong>{{
                    form.valores.value[i] === null ? '—' : formatarCentavos(form.valores.value[i]!)
                  }}</strong>
                  <span v-if="erroDo(`lancamentos.${i}.valor`)" class="block text-red-700">{{
                    erroDo(`lancamentos.${i}.valor`)
                  }}</span>
                </p>
                <BaseInput
                  v-model="lancamento.data_competencia"
                  tipo="date"
                  label="Competência"
                  obrigatorio
                  :erro="erroDo(`lancamentos.${i}.data_competencia`)"
                />
                <RateioEditor
                  v-model="lancamento.rateios"
                  :funcionarios="funcionarios"
                  :valor="form.valores.value[i] ?? null"
                  :erros="
                    Object.fromEntries(
                      Object.entries(form.erros.value)
                        .filter(([k]) => k.startsWith(`lancamentos.${i}.rateios`))
                        .map(([k, v]) => [
                          k.replace(`lancamentos.${i}.`, '').replace(/\.(\d+)\./, '[$1].'),
                          v,
                        ]),
                    )
                  "
                />
                <p v-if="erroDo(`lancamentos.${i}.rateios`)" class="text-sm text-red-700">
                  {{ erroDo(`lancamentos.${i}.rateios`) }}
                </p>
              </article>
              <BaseButton
                v-if="form.modo.value === 'agrupado'"
                variante="secundario"
                @click="form.adicionarGrupo()"
              >
                Adicionar lançamento
              </BaseButton>
              <p class="text-sm" aria-live="polite">
                Soma dos lançamentos: <strong>{{ formatarCentavos(form.soma.value) }}</strong>
                <template v-if="form.cabecalho.valor_total !== null">
                  de {{ formatarCentavos(form.cabecalho.valor_total) }}
                  <span v-if="form.diferenca.value < 0" class="text-red-700">(passa do total)</span>
                  <span v-else-if="form.diferenca.value > 0" class="text-amber-800">
                    (faltam {{ formatarCentavos(form.diferenca.value as never) }}: marque itens
                    ignorados)
                  </span>
                </template>
              </p>
              <p v-if="erroDo('lancamentos')" role="alert" class="text-sm text-red-700">
                {{ erroDo('lancamentos') }}
              </p>
              <p v-if="erroDo('ignorados')" role="alert" class="text-sm text-red-700">
                {{ erroDo('ignorados') }}
              </p>
            </section>
          </fieldset>

          <div
            v-if="revisavel"
            class="sticky bottom-0 flex flex-wrap gap-2 border-t border-slate-200 bg-white py-3"
          >
            <BaseButton v-shortcut="'ctrl+enter'" tipo="submit" :carregando="enviando"
              >Aprovar</BaseButton
            >
            <BaseButton variante="secundario" :desabilitado="enviando" @click="salvarRascunho"
              >Salvar rascunho</BaseButton
            >
            <BaseButton variante="perigo" :desabilitado="enviando" @click="modalRejeitar = true"
              >Rejeitar</BaseButton
            >
          </div>
        </form>
      </div>
    </template>

    <ModalMotivo
      v-model:aberto="modalRejeitar"
      titulo="Rejeitar documento"
      rotulo-confirmar="Rejeitar"
      :enviando="rejeitando"
      :erro-api="erroRejeicao"
      @confirmar="rejeitar"
    />

    <BaseModal v-model:aberto="confirmarAvisos" titulo="Aprovar com avisos?" tamanho="pequeno">
      <p class="text-sm">A extração deixou avisos. Você conferiu os campos?</p>
      <ul class="mt-2 list-disc pl-5 text-sm">
        <li v-for="a in avisos" :key="a.codigo + a.detalhe">{{ a.detalhe }}</li>
      </ul>
      <template #rodape>
        <BaseButton variante="secundario" @click="confirmarAvisos = false">Voltar</BaseButton>
        <BaseButton :carregando="enviando" @click="aprovar">Aprovar mesmo assim</BaseButton>
      </template>
    </BaseModal>

    <BaseModal
      :aberto="conflito !== null"
      titulo="Documento alterado"
      tamanho="pequeno"
      @update:aberto="(v) => !v && (conflito = null)"
    >
      <p class="text-sm">
        {{ conflito?.alteradoPor ?? 'Outra pessoa' }} alterou este documento depois que você abriu.
        Recarregue para ver a versão atual; o que você digitou fica guardado numa cópia.
      </p>
      <template #rodape>
        <BaseButton @click="recarregarAposConflito">Recarregar</BaseButton>
      </template>
    </BaseModal>

    <BaseModal v-model:aberto="ajudaAberta" titulo="Atalhos de teclado" tamanho="pequeno">
      <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
        <template v-for="a in listaAtalhos" :key="a.teclas">
          <dt>
            <kbd class="rounded border px-1">{{ a.teclas }}</kbd>
          </dt>
          <dd>{{ a.descricao }}</dd>
        </template>
      </dl>
    </BaseModal>
  </div>
</template>
