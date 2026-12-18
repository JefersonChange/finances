<!--
  O QUE É: fila de documentos: status de cada um em tempo real, quem está revisando e as ações
    "Revisar", "Reprocessar" e "Excluir" (só comprovante de gasto ou retorno, Spec 05 RN-17).
  POR QUE EXISTE: [Spec 05 seção 8] acompanhar a extração dos anexos e escolher o próximo a conferir.
    O envio fica no rascunho do lançamento ([ADR 11]).
  QUEM USA: rota /documentos (todos os papéis; `consulta` vê o status, sem ações, Q05.4).
  CONCEITOS:
    - [Vue] useExtractionStatus: polling de 3 s só dos documentos não finais; para com a aba oculta.
    - [Vue] KeepAlive (AppLayout): voltar da revisão mantém filtro e página.
    - [Vue] useFilters: filtro de status na URL.
-->
<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BasePaginacao from '@/components/base/BasePaginacao.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import StatusDocumentoBadge from '@/components/documentos/StatusDocumentoBadge.vue'
import { useApi } from '@/composables/useApi'
import { useExtractionStatus } from '@/composables/useExtractionStatus'
import { useFilters } from '@/composables/useFilters'
import { usePagination } from '@/composables/usePagination'
import { mensagemDoErro } from '@/services/api/erros'
import { excluirDocumento, listarDocumentos, reprocessarDocumento } from '@/services/api/documentos'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import {
  ROTULO_STATUS_DOCUMENTO,
  STATUS_EM_PROCESSAMENTO,
  type Documento,
  type StatusDocumento,
} from '@/types/documento'
import { formatarDataHora } from '@/utils/formatar'

const auth = useAuthStore()
const notificacoes = useNotificacoesStore()
const opera = computed(() => auth.temPapel('admin', 'revisor'))

const { dados, carregando, erro, executar } = useApi(
  listarDocumentos,
  'Não foi possível carregar a fila.',
)
let ultimos: { status?: StatusDocumento; page?: number } = {}

const { filtros, pagina } = useFilters(
  { status: undefined } as { status: StatusDocumento | undefined },
  (atuais, paginaAtual) => {
    ultimos = { status: atuais.status, page: paginaAtual }
    void executar(ultimos)
  },
)
const recarregar = () => executar(ultimos)
const { ultimaPagina, resumo } = usePagination(computed(() => dados.value?.meta))

const filtroStatus = computed({
  get: () => filtros.status ?? null,
  set: (v: StatusDocumento | null) => {
    filtros.status = v ?? undefined
  },
})
const opcoesStatus = (Object.keys(ROTULO_STATUS_DOCUMENTO) as StatusDocumento[]).map<
  OpcaoSelect<StatusDocumento>
>((valor) => ({ valor, rotulo: ROTULO_STATUS_DOCUMENTO[valor] }))

const idsEmProcessamento = computed(() =>
  (dados.value?.data ?? [])
    .filter((d) => STATUS_EM_PROCESSAMENTO.includes(d.status))
    .map((d) => d.id),
)
const { falhou, acompanhar } = useExtractionStatus(idsEmProcessamento, (s) => {
  const lista = dados.value
  if (!lista) return
  // Lista em shallowRef: troca o objeto inteiro para a tabela redesenhar.
  dados.value = {
    ...lista,
    data: lista.data.map((d) =>
      d.id === s.id
        ? {
            ...d,
            status: s.status,
            version: s.version,
            erro: s.erro,
            revisando_por: s.revisando_por ? { id: 0, nome: s.revisando_por, desde: '' } : null,
          }
        : d,
    ),
  }
})

function podeExcluir(documento: Documento): boolean {
  const direcao = documento.lancamento?.tipo?.direcao
  return direcao === 'CUSTO' || direcao === 'RETORNO'
}

async function excluir(documento: Documento) {
  const confirma = window.confirm(
    `Excluir o comprovante "${documento.nome_original}"? O gasto ou retorno continua; só o arquivo some.`,
  )
  if (!confirma) return
  try {
    await excluirDocumento(documento.id)
    notificacoes.sucesso('Comprovante excluído.')
    await recarregar()
  } catch (e) {
    notificacoes.erro(mensagemDoErro(e, 'Não foi possível excluir o comprovante.'))
  }
}

async function reprocessar(documento: Documento) {
  try {
    await reprocessarDocumento(documento.id)
    notificacoes.sucesso('Documento enviado para processar de novo.')
    await recarregar()
    acompanhar(documento.id)
  } catch (e) {
    notificacoes.erro(mensagemDoErro(e, 'Não foi possível reprocessar.'))
  }
}

const colunas = computed<ColunaTabela<Documento>[]>(() => [
  { chave: 'nome_original', titulo: 'Arquivo' },
  { chave: 'status', titulo: 'Status' },
  { chave: 'revisando', titulo: 'Revisando' },
  { chave: 'created_at', titulo: 'Enviado em', formatar: (d) => formatarDataHora(d.created_at) },
  { chave: 'enviado_por', titulo: 'Por', formatar: (d) => d.enviado_por.nome },
  ...(opera.value
    ? [{ chave: 'acoes', titulo: 'Ações', tituloOculto: true, alinhamento: 'direita' as const }]
    : []),
])
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <h1 class="text-2xl font-semibold text-slate-900">Documentos</h1>
      <RouterLink
        v-if="opera"
        :to="{ name: 'itens' }"
        class="rounded-md bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
        >Novo lançamento (no item)</RouterLink
      >
    </div>

    <div class="max-w-xs">
      <BaseSelect v-model="filtroStatus" label="Status" vazio="Todos" :opcoes="opcoesStatus" />
    </div>

    <p v-if="falhou" class="text-sm text-amber-800" role="status">
      Sem conexão para atualizar o status; tentando de novo…
    </p>
    <BaseDataTable
      :colunas="colunas"
      :linhas="dados?.data ?? []"
      :carregando="carregando && !dados"
      :erro="erro"
      mensagem-vazio="Nenhum documento na fila."
      legenda="Fila de documentos"
      @tentar-de-novo="recarregar"
    >
      <template #cell-status="{ linha }">
        <StatusDocumentoBadge :status="linha.status" />
        <span v-if="linha.status === 'FALHA' && linha.erro" class="block text-xs text-red-700">{{
          linha.erro.mensagem
        }}</span>
      </template>
      <template #cell-revisando="{ linha }">{{ linha.revisando_por?.nome ?? '—' }}</template>
      <template #cell-acoes="{ linha }">
        <div class="flex justify-end gap-2">
          <RouterLink
            v-if="linha.status === 'AGUARDANDO_REVISAO' || linha.status === 'FALHA'"
            :to="{ name: 'documento-revisao', params: { id: linha.id } }"
            class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Revisar ${linha.nome_original}`"
            >Revisar</RouterLink
          >
          <BaseButton
            v-if="linha.status === 'FALHA' && linha.erro?.codigo !== 'DUPLICADO_CHAVE'"
            variante="secundario"
            @click="reprocessar(linha)"
            >Reprocessar</BaseButton
          >
          <BaseButton
            v-if="podeExcluir(linha)"
            variante="perigo"
            :aria-label="`Excluir ${linha.nome_original}`"
            @click="excluir(linha)"
            >Excluir</BaseButton
          >
        </div>
      </template>
    </BaseDataTable>

    <BasePaginacao v-if="dados" v-model="pagina" :ultima-pagina="ultimaPagina" :resumo="resumo" />
  </div>
</template>
