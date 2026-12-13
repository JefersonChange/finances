<!--
  O QUE É: conferência do anexo: comprovante à esquerda, dados fiscais à direita.
  POR QUE EXISTE: [Spec 08] [ADR 11] conferir o anexo NÃO cria nem aprova o lançamento. Tipo só
    leitura. O texto extraído é dado, nunca instrução.
  QUEM USA: rota /documentos/:id/revisao (admin e revisor).
  CONCEITOS:
    - [Vue] defineAsyncComponent + Suspense: o visualizador (o pedaço mais pesado) só é baixado
      quando a tela abre; enquanto carrega, o #fallback mostra um skeleton.
    - [Vue] provide (ContextoRevisao): campo em foco ↔ retângulo destacado no documento.
    - [Vue] v-shortcut e useKeyboardShortcuts: Ctrl+Enter confere o anexo, Alt+↑/↓ anda entre os campos.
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
import { RouterLink, useRouter } from 'vue-router'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import ExtractionField from '@/components/documentos/ExtractionField.vue'
import StatusDocumentoBadge from '@/components/documentos/StatusDocumentoBadge.vue'
import {
  CHAVE_CONTEXTO_REVISAO,
  type ContextoRevisao,
} from '@/components/documentos/contextoRevisao'
import ModalMotivo from '@/components/lancamentos/ModalMotivo.vue'
import { useExtractionStatus } from '@/composables/useExtractionStatus'
import { useKeyboardShortcuts } from '@/composables/useKeyboardShortcuts'
import { useRevisaoForm } from '@/composables/useRevisaoForm'
import { useUnsavedChanges } from '@/composables/useUnsavedChanges'
import {
  aprovarRevisao,
  batimentoRevisao,
  buscarDocumento,
  copiarCamposParaLancamento,
  iniciarRevisao,
  liberarRevisao,
  rejeitarRevisao,
  salvarRevisao,
} from '@/services/api/documentos'
import { corpoDoErro, extrairErros422, mensagemDoErro, statusHttp } from '@/services/api/erros'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { STATUS_EM_PROCESSAMENTO, type BBox, type Documento } from '@/types/documento'
import { ROTULO_DIRECAO, type Direcao } from '@/types/lancamento'
import { rotaEditarDeLancamento } from '@/utils/rotasFuncionarioLancamento'
import { centavosParaDecimal } from '@/utils/dinheiro'
import { formatarCentavos, formatarDataHora } from '@/utils/formatar'

// [Vue] defineAsyncComponent: ver comentário no topo.
const DocumentViewer = defineAsyncComponent(
  () => import('@/components/documentos/DocumentViewer.vue'),
)

const props = defineProps<{ id: string }>()
const router = useRouter()
const notificacoes = useNotificacoesStore()
const form = useRevisaoForm()

const documento = ref<Documento | null>(null)
const carregando = ref(true)
const erroCarga = ref<string | null>(null)
const outroRevisor = ref<{ nome: string; desde: string } | null>(null)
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

const tipoLancamento = computed(() => documento.value?.lancamento?.tipo ?? null)
const rotaLancamento = computed(() => {
  const l = documento.value?.lancamento
  if (!l?.tipo?.direcao) return null
  return rotaEditarDeLancamento(l.id, l.tipo.direcao as Direcao, l.funcionario_id)
})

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
})
onBeforeUnmount(() => {
  if (batimento) clearInterval(batimento)
  if (revisavel.value) void liberarRevisao(idNumero.value).catch(() => undefined)
})

watch(
  () => [form.cabecalho, form.itens.value],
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
    await aprovarRevisao(doc.id, corpo)
    liberar()
    sujo.value = false
    notificacoes.sucesso(
      'Comprovante conferido. O lançamento continua rascunho até você aprová-lo.',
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

async function copiarCampo(campo: 'valor_total' | 'data_emissao') {
  const doc = documento.value
  if (!doc) return
  const valores: { valor_total?: string | null; data_emissao?: string | null } = {}
  if (campo === 'valor_total') {
    if (form.cabecalho.valor_total === null) {
      notificacoes.erro('Informe o valor total antes de copiar.')
      return
    }
    valores.valor_total = centavosParaDecimal(form.cabecalho.valor_total)
  } else {
    if (!form.cabecalho.data_emissao) {
      notificacoes.erro('Informe a data de emissão antes de copiar.')
      return
    }
    valores.data_emissao = form.cabecalho.data_emissao
  }
  enviando.value = true
  try {
    await copiarCamposParaLancamento(doc.id, doc.version, [campo], valores)
    notificacoes.sucesso('Copiado para o rascunho do lançamento. O tipo não muda.')
  } catch (e) {
    if (!tratarConflito(e)) notificacoes.erro(mensagemDoErro(e, 'Não foi possível copiar.'))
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
  { teclas: 'Ctrl + Enter', descricao: 'Conferir o anexo (pede confirmação se houver aviso)' },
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
      <p
        v-if="documento.lancamento"
        class="rounded border border-slate-200 bg-slate-50 p-3 text-sm text-slate-800"
      >
        Anexo do lançamento
        <RouterLink
          v-if="rotaLancamento"
          :to="rotaLancamento"
          class="font-medium text-blue-700 underline"
          >{{ documento.lancamento.descricao }}</RouterLink
        >
        <span v-else class="font-medium">{{ documento.lancamento.descricao }}</span>
        · tipo
        <strong>{{
          tipoLancamento
            ? `${tipoLancamento.nome} (${ROTULO_DIRECAO[tipoLancamento.direcao]})`
            : '—'
        }}</strong>
        (só leitura nesta tela).
      </p>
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

            <p class="flex flex-wrap gap-2 text-sm">
              <BaseButton
                variante="secundario"
                :desabilitado="enviando || documento.lancamento?.status !== 'RASCUNHO'"
                @click="copiarCampo('valor_total')"
              >
                Copiar valor para o lançamento
              </BaseButton>
              <BaseButton
                variante="secundario"
                :desabilitado="enviando || documento.lancamento?.status !== 'RASCUNHO'"
                @click="copiarCampo('data_emissao')"
              >
                Copiar data para o lançamento
              </BaseButton>
            </p>

            <section v-if="form.itens.value.length" aria-labelledby="titulo-itens">
              <h2 id="titulo-itens" class="mb-2 text-lg font-semibold">Itens da nota</h2>
              <p class="mb-2 text-sm text-slate-600">
                Só para conferir o total; não viram lançamentos.
              </p>
              <table class="w-full text-sm">
                <thead>
                  <tr class="text-left text-slate-600">
                    <th class="py-1">Descrição</th>
                    <th class="py-1">Valor</th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="(item, i) in form.itens.value"
                    :key="i"
                    class="align-top"
                    :data-campo="`itens.${i}.valor_total`"
                  >
                    <td class="py-1 pr-2">{{ item.descricao }}</td>
                    <td class="py-1">
                      {{ item.valor === null ? '—' : formatarCentavos(item.valor) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </section>
          </fieldset>

          <div
            v-if="revisavel"
            class="sticky bottom-0 flex flex-wrap gap-2 border-t border-slate-200 bg-white py-3"
          >
            <BaseButton v-shortcut="'ctrl+enter'" tipo="submit" :carregando="enviando"
              >Conferir anexo</BaseButton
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

    <BaseModal v-model:aberto="confirmarAvisos" titulo="Conferir com avisos?" tamanho="pequeno">
      <p class="text-sm">A extração deixou avisos. Você conferiu os campos?</p>
      <ul class="mt-2 list-disc pl-5 text-sm">
        <li v-for="a in avisos" :key="a.codigo + a.detalhe">{{ a.detalhe }}</li>
      </ul>
      <template #rodape>
        <BaseButton variante="secundario" @click="confirmarAvisos = false">Voltar</BaseButton>
        <BaseButton :carregando="enviando" @click="aprovar">Conferir mesmo assim</BaseButton>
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
