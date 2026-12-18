<!--
  O QUE É: zona de comprovantes no cadastro do lançamento (lista + envio com progresso).
  POR QUE EXISTE: [ADR 11] depois do tipo, o comprovante entra; a extração preenche valor, data e descrição.
    Extração não escolhe tipo.
  QUEM USA: views/lancamentos/LancamentoFormView.vue.
  CONCEITOS:
    - [Vue] reactive em lista: cada arquivo tem o próprio progresso.
    - Cadastro: POST /documentos. Rascunho já salvo: POST /lancamentos/{id}/documentos.
    - [Spec 05 RN-17] Com o lançamento já salvo, dá para excluir o comprovante. O gasto ou
      retorno continua. Anexo ainda sem vínculo (cadastro antes do salvar) não tem o botão.
  VEJA TAMBÉM: services/api/documentos.ts, docs/adr/0011-documento-anexo-do-lancamento.md.
-->
<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, useTemplateRef, watch } from 'vue'
import { RouterLink } from 'vue-router'
import BaseButton from '@/components/base/BaseButton.vue'
import StatusDocumentoBadge from '@/components/documentos/StatusDocumentoBadge.vue'
import { useExtractionStatus } from '@/composables/useExtractionStatus'
import { buscarDocumento, enviarDocumento, excluirDocumento } from '@/services/api/documentos'
import { corpoDoErro, extrairErros422, mensagemDoErro, statusHttp } from '@/services/api/erros'
import { buscarLancamento } from '@/services/api/lancamentos'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { STATUS_EM_PROCESSAMENTO, type Documento, type StatusDocumento } from '@/types/documento'
import type { Lancamento } from '@/types/lancamento'

const TAMANHO_MAXIMO = 20 * 1024 * 1024
const MAXIMO_POR_ENVIO = 20
const SIMULTANEOS = 3
const ACEITOS =
  '.pdf,.xml,.jpg,.jpeg,.png,.heic,.heif,.webp,application/pdf,text/xml,application/xml,image/*'

const props = defineProps<{
  lancamentoId: number | null
  somenteLeitura: boolean
  /** O cadastro começa pelo tipo; sem tipo o envio fica bloqueado. */
  envioLiberado: boolean
}>()
const emit = defineEmits<{
  extraido: [documento: Documento]
  visualizar: [id: number]
  excluido: [id: number]
}>()

const auth = useAuthStore()
const notificacoes = useNotificacoesStore()
const excluindoId = ref<number | null>(null)
const podeExcluir = computed(
  () => props.lancamentoId !== null && auth.temPapel('admin', 'revisor'),
)

interface LinhaEnvio {
  chave: number
  arquivo: File
  miniatura: string | null
  progresso: number
  estado: 'fila' | 'enviando' | 'enviado' | 'duplicado' | 'erro'
  mensagem: string
  documentoId: number | null
  status: StatusDocumento | null
}

const anexos = ref<NonNullable<Lancamento['documentos']>>([])
const linhas = reactive<LinhaEnvio[]>([])
const arrastando = ref(false)
const seletor = useTemplateRef<HTMLInputElement>('seletor')
let proximaChave = 0
const idDoLancamento = ref<number | null>(props.lancamentoId)

async function recarregarAnexos() {
  if (idDoLancamento.value === null) return
  const l = await buscarLancamento(idDoLancamento.value)
  anexos.value = l.documentos ?? []
}

onMounted(() => {
  void recarregarAnexos().catch(() => undefined)
})
watch(
  () => props.lancamentoId,
  (id) => {
    idDoLancamento.value = id
    void recarregarAnexos().catch(() => undefined)
    if (id !== null) void processarFila()
  },
)

const linhasAtivas = computed(() =>
  linhas.filter((l) => l.estado !== 'enviado' || !anexos.value.some((d) => d.id === l.documentoId)),
)

const idsEnviados = computed(() => [
  ...anexos.value.map((d) => d.id),
  ...linhas.flatMap((l) => (l.estado === 'enviado' && l.documentoId ? [l.documentoId] : [])),
])
useExtractionStatus(idsEnviados, (s) => {
  const anexo = anexos.value.find((d) => d.id === s.id)
  if (anexo) anexo.status = s.status
  const linha = linhas.find((l) => l.documentoId === s.id)
  if (linha) linha.status = s.status
  if (!STATUS_EM_PROCESSAMENTO.includes(s.status)) {
    void avisarExtraido(s.id)
  }
})

function icone(arquivo: File): string {
  if (arquivo.name.toLowerCase().endsWith('.xml')) return 'XML'
  if (arquivo.type === 'application/pdf' || arquivo.name.toLowerCase().endsWith('.pdf'))
    return 'PDF'
  return 'IMG'
}

function adicionar(lista: FileList | null) {
  if (!lista || props.somenteLeitura || !props.envioLiberado) return
  const arquivos = [...lista].slice(0, MAXIMO_POR_ENVIO)
  if (lista.length > MAXIMO_POR_ENVIO) {
    window.alert(
      `Envie no máximo ${MAXIMO_POR_ENVIO} arquivos por vez; os primeiros ${MAXIMO_POR_ENVIO} foram aceitos.`,
    )
  }
  for (const arquivo of arquivos) {
    linhas.push({
      chave: proximaChave++,
      arquivo,
      miniatura: arquivo.type.startsWith('image/') ? URL.createObjectURL(arquivo) : null,
      progresso: 0,
      estado: arquivo.size > TAMANHO_MAXIMO ? 'erro' : 'fila',
      mensagem: arquivo.size > TAMANHO_MAXIMO ? 'Arquivo maior que 20 MB.' : '',
      documentoId: null,
      status: null,
    })
  }
  void processarFila()
}

let ativos = 0
async function processarFila() {
  while (ativos < SIMULTANEOS) {
    const linha = linhas.find((l) => l.estado === 'fila')
    if (!linha) return
    ativos++
    linha.estado = 'enviando'
    void enviar(linha).finally(() => {
      ativos--
      void processarFila()
    })
  }
}

async function enviar(linha: LinhaEnvio) {
  try {
    const documento = await enviarDocumento(
      linha.arquivo,
      (p) => (linha.progresso = p),
      idDoLancamento.value,
    )
    linha.estado = 'enviado'
    linha.progresso = 100
    linha.documentoId = documento.id
    linha.status = documento.status
    emit('visualizar', documento.id)
    anexos.value = [
      ...anexos.value.filter((d) => d.id !== documento.id),
      {
        id: documento.id,
        nome_original: documento.nome_original,
        status: documento.status,
        erro: documento.erro,
      },
    ]
    void recarregarAnexos().catch(() => undefined)
    if (!STATUS_EM_PROCESSAMENTO.includes(documento.status)) {
      void avisarExtraido(documento.id)
    }
  } catch (e) {
    if (statusHttp(e) === 409) {
      linha.estado = 'duplicado'
      linha.documentoId = corpoDoErro<{ documento_id: number }>(e)?.documento_id ?? null
      linha.mensagem = 'Este arquivo já foi enviado.'
    } else {
      linha.estado = 'erro'
      const campos = extrairErros422(e)
      linha.mensagem = campos
        ? Object.values(campos).join(' ')
        : mensagemDoErro(e, 'Falha no envio.')
    }
  }
}

function aoSoltar(evento: DragEvent) {
  arrastando.value = false
  adicionar(evento.dataTransfer?.files ?? null)
}

function aoEscolher(evento: Event) {
  const entrada = evento.target as HTMLInputElement
  adicionar(entrada.files)
  entrada.value = ''
}

async function excluir(documento: { id: number; nome_original: string }) {
  if (excluindoId.value !== null) return
  const confirma = window.confirm(
    `Excluir o comprovante "${documento.nome_original}"? O gasto ou retorno continua; só o arquivo some.`,
  )
  if (!confirma) return
  excluindoId.value = documento.id
  try {
    await excluirDocumento(documento.id)
    anexos.value = anexos.value.filter((d) => d.id !== documento.id)
    const indice = linhas.findIndex((l) => l.documentoId === documento.id)
    if (indice >= 0) linhas.splice(indice, 1)
    emit('excluido', documento.id)
    notificacoes.sucesso('Comprovante excluído.')
  } catch (e) {
    notificacoes.erro(mensagemDoErro(e, 'Não foi possível excluir o comprovante.'))
  } finally {
    excluindoId.value = null
  }
}

async function avisarExtraido(id: number) {
  try {
    emit('extraido', await buscarDocumento(id))
  } catch {
    /* a extração ainda pode ser consultada na fila */
  }
}

function idsAnexados(): number[] {
  return [
    ...new Set([
      ...anexos.value.map((d) => d.id),
      ...linhas.flatMap((l) => (l.documentoId ? [l.documentoId] : [])),
    ]),
  ]
}

defineExpose({ idsAnexados })

onBeforeUnmount(() => {
  for (const l of linhas) if (l.miniatura) URL.revokeObjectURL(l.miniatura)
})
</script>

<template>
  <section aria-labelledby="titulo-anexos" class="flex flex-col gap-3">
    <h2 id="titulo-anexos" class="text-lg font-semibold text-slate-900">Comprovantes</h2>
    <p class="text-sm text-slate-600">
      Com o tipo escolhido, anexe o comprovante. A leitura preenche valor, data e descrição; o
      arquivo fica visível ao lado para você conferir antes de salvar.
    </p>
    <p v-if="!envioLiberado && !somenteLeitura" class="text-sm text-amber-800">
      Escolha o tipo acima para liberar o anexo.
    </p>

    <ul v-if="anexos.length" class="divide-y divide-slate-200 rounded border border-slate-200">
      <li v-for="d in anexos" :key="d.id" class="flex flex-wrap items-center gap-2 p-3 text-sm">
        <button
          type="button"
          class="min-w-0 flex-1 truncate text-left font-medium text-blue-800 underline focus-visible:outline-2 focus-visible:outline-blue-600"
          @click="emit('visualizar', d.id)"
        >
          {{ d.nome_original }}
        </button>
        <StatusDocumentoBadge :status="d.status as StatusDocumento" />
        <RouterLink
          v-if="d.status === 'AGUARDANDO_REVISAO' || d.status === 'FALHA'"
          :to="{ name: 'documento-revisao', params: { id: d.id } }"
          class="text-blue-700 underline"
          >Revisar</RouterLink
        >
        <button
          v-if="podeExcluir"
          type="button"
          class="rounded px-2 py-1 text-red-800 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 disabled:opacity-60"
          :aria-label="`Excluir ${d.nome_original}`"
          :disabled="excluindoId === d.id"
          @click="excluir(d)"
        >
          Excluir
        </button>
      </li>
    </ul>
    <p v-else-if="!linhasAtivas.length" class="text-sm text-slate-500">Nenhum comprovante ainda.</p>

    <template v-if="!somenteLeitura && envioLiberado">
      <div
        class="flex flex-col items-center gap-3 rounded-lg border-2 border-dashed p-6 text-center"
        :class="arrastando ? 'border-blue-600 bg-blue-50' : 'border-slate-300 bg-slate-50'"
        @dragover.prevent="arrastando = true"
        @dragleave="arrastando = false"
        @drop.prevent="aoSoltar"
      >
        <p class="text-slate-700">Arraste os arquivos para cá</p>
        <p class="text-sm text-slate-500">XML de NF-e, PDF, JPEG, PNG, HEIC ou WEBP · até 20 MB</p>
        <BaseButton @click="seletor?.click()">Escolher arquivos</BaseButton>
        <input
          ref="seletor"
          type="file"
          multiple
          :accept="ACEITOS"
          class="sr-only"
          tabindex="-1"
          aria-label="Escolher arquivos"
          data-testid="seletor-arquivos"
          @change="aoEscolher"
        />
      </div>

      <ul v-if="linhasAtivas.length" class="divide-y divide-slate-200 rounded border border-slate-200" aria-live="polite">
        <li v-for="l in linhasAtivas" :key="l.chave" class="flex items-center gap-3 p-3">
          <img v-if="l.miniatura" :src="l.miniatura" alt="" class="size-12 rounded object-cover" />
          <span
            v-else
            class="flex size-12 items-center justify-center rounded bg-slate-100 text-xs font-semibold text-slate-600"
            aria-hidden="true"
            >{{ icone(l.arquivo) }}</span
          >
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium">{{ l.arquivo.name }}</p>
            <progress
              v-if="l.estado === 'enviando'"
              class="w-full"
              max="100"
              :value="l.progresso"
              :aria-label="`Enviando ${l.arquivo.name}`"
            >
              {{ l.progresso }}%
            </progress>
            <p v-else-if="l.estado === 'fila'" class="text-sm text-slate-500">
              Na fila…
            </p>
            <p v-else-if="l.estado === 'enviado'" class="flex items-center gap-2 text-sm text-green-800">
              Enviado
              <StatusDocumentoBadge v-if="l.status" :status="l.status" />
            </p>
            <p v-else-if="l.estado === 'duplicado'" class="text-sm text-amber-800">
              {{ l.mensagem }}
              <RouterLink
                v-if="l.documentoId"
                :to="{ name: 'documento-revisao', params: { id: l.documentoId } }"
                class="text-blue-700 underline"
                >Ver o documento já enviado</RouterLink
              >
            </p>
            <p v-else role="alert" class="text-sm text-red-700">{{ l.mensagem }}</p>
          </div>
        </li>
      </ul>
    </template>
  </section>
</template>
