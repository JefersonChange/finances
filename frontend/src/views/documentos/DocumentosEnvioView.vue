<!--
  O QUE É: envio de comprovantes: arrastar e soltar (ou "Escolher arquivos"), com progresso e
    resultado por arquivo.
  POR QUE EXISTE: [Spec 05 seção 8] receber NF-e (XML), PDFs e fotos de cupons. Duplicata é
    barrada pelo backend (I6) e aparece aqui com link para o original.
  QUEM USA: rota /documentos/enviar (admin e revisor).
  CONCEITOS:
    - Arrastar e soltar: eventos `dragover`/`drop` do navegador; o botão é a alternativa por
      teclado (a área de soltar não é o único caminho, Spec 13 acessibilidade).
    - Um arquivo por requisição, até 3 ao mesmo tempo: cada um tem sua barra de progresso
      (`onUploadProgress` do Axios).
    - [Vue] reactive em lista: cada linha atualiza o próprio progresso.
    - [Vue] useTemplateRef: o botão abre o <input type="file"> escondido.
    - Miniatura: `URL.createObjectURL` para imagens (liberada com `revokeObjectURL` ao sair).
-->
<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, useTemplateRef } from 'vue'
import { RouterLink } from 'vue-router'
import BaseButton from '@/components/base/BaseButton.vue'
import StatusDocumentoBadge from '@/components/documentos/StatusDocumentoBadge.vue'
import { useExtractionStatus } from '@/composables/useExtractionStatus'
import { enviarDocumento } from '@/services/api/documentos'
import { corpoDoErro, extrairErros422, mensagemDoErro, statusHttp } from '@/services/api/erros'
import type { StatusDocumento } from '@/types/documento'

const TAMANHO_MAXIMO = 20 * 1024 * 1024
const MAXIMO_POR_ENVIO = 20
const SIMULTANEOS = 3
const ACEITOS =
  '.pdf,.xml,.jpg,.jpeg,.png,.heic,.heif,.webp,application/pdf,text/xml,application/xml,image/*'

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

const linhas = reactive<LinhaEnvio[]>([])
const arrastando = ref(false)
const seletor = useTemplateRef<HTMLInputElement>('seletor')
let proximaChave = 0

const idsEnviados = computed(() =>
  linhas.flatMap((l) => (l.estado === 'enviado' && l.documentoId ? [l.documentoId] : [])),
)
useExtractionStatus(idsEnviados, (s) => {
  const linha = linhas.find((l) => l.documentoId === s.id)
  if (linha) linha.status = s.status
})

function icone(arquivo: File): string {
  if (arquivo.name.toLowerCase().endsWith('.xml')) return 'XML'
  if (arquivo.type === 'application/pdf' || arquivo.name.toLowerCase().endsWith('.pdf'))
    return 'PDF'
  return 'IMG'
}

function adicionar(lista: FileList | null) {
  if (!lista) return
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
    const documento = await enviarDocumento(linha.arquivo, (p) => (linha.progresso = p))
    linha.estado = 'enviado'
    linha.progresso = 100
    linha.documentoId = documento.id
    linha.status = documento.status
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

onBeforeUnmount(() => {
  for (const l of linhas) if (l.miniatura) URL.revokeObjectURL(l.miniatura)
})
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-2xl font-semibold text-slate-900">Enviar documentos</h1>

    <div
      class="flex flex-col items-center gap-3 rounded-lg border-2 border-dashed p-8 text-center"
      :class="arrastando ? 'border-blue-600 bg-blue-50' : 'border-slate-300 bg-white'"
      @dragover.prevent="arrastando = true"
      @dragleave="arrastando = false"
      @drop.prevent="aoSoltar"
    >
      <p class="text-slate-700">Arraste os arquivos para cá</p>
      <p class="text-sm text-slate-500">
        XML de NF-e, PDF, JPEG, PNG, HEIC ou WEBP · até 20 MB · até 20 por vez
      </p>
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

    <ul
      v-if="linhas.length"
      class="divide-y divide-slate-200 rounded border border-slate-200 bg-white"
      aria-live="polite"
    >
      <li v-for="l in linhas" :key="l.chave" class="flex items-center gap-3 p-3">
        <img v-if="l.miniatura" :src="l.miniatura" alt="" class="size-12 rounded object-cover" />
        <span
          v-else
          class="flex size-12 items-center justify-center rounded bg-slate-100 text-xs font-semibold text-slate-600"
          aria-hidden="true"
        >
          {{ icone(l.arquivo) }}
        </span>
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
          <p v-else-if="l.estado === 'fila'" class="text-sm text-slate-500">Na fila…</p>
          <p
            v-else-if="l.estado === 'enviado'"
            class="flex items-center gap-2 text-sm text-green-800"
          >
            Enviado
            <StatusDocumentoBadge v-if="l.status" :status="l.status" />
            <RouterLink
              v-if="l.status === 'AGUARDANDO_REVISAO' || l.status === 'FALHA'"
              :to="{ name: 'documento-revisao', params: { id: l.documentoId } }"
              class="text-blue-700 underline"
              >Revisar</RouterLink
            >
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

    <RouterLink :to="{ name: 'documentos' }" class="inline-block text-blue-700 underline"
      >Ir para a fila de documentos</RouterLink
    >
  </div>
</template>
