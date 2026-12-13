<!--
  O QUE É: lista de lançamentos com filtros (texto, tipo, direção, status, origem, período) e as
    ações de cada linha conforme o papel e o status.
  POR QUE EXISTE: [Spec 04 seção 8] onde rascunhos são revisados e aprovados por um humano.
    [Invariante I1] "Aprovar" é sempre o clique de uma pessoa; o backend grava quem aprovou.
  QUEM USA: rota /lancamentos (dentro do KeepAlive do AppLayout).
  CONCEITOS:
    - [Vue] useFilters: filtros na URL; useApi com shallowRef (lista grande, ver useApi.ts).
    - [Vue] v-memo no BaseDataTable: só a linha alterada é redesenhada após aprovar.
    - 409 (conflito: já aprovado por outra pessoa, mês fechado) → mensagem do backend.
    - [Spec 10 RN-16] aprovado de mês ABERTO: admin "Desaprovar"; de mês FECHADO: admin/revisor
      "Ajustar" (ModalAjuste cria o rascunho AJUSTE no mês corrente, Spec 04 RN-14).
  VEJA TAMBÉM: docs/specs/04-lancamentos-e-rateio.md, services/api/lancamentos.ts.
-->
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import BaseBadge from '@/components/base/BaseBadge.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BasePaginacao from '@/components/base/BasePaginacao.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import ModalAjuste from '@/components/lancamentos/ModalAjuste.vue'
import ModalMotivo from '@/components/lancamentos/ModalMotivo.vue'
import StatusLancamentoBadge from '@/components/lancamentos/StatusLancamentoBadge.vue'
import { useApi } from '@/composables/useApi'
import { useFilters } from '@/composables/useFilters'
import { usePagination } from '@/composables/usePagination'
import { extrairErros422, mensagemDoErro } from '@/services/api/erros'
import {
  ajustarLancamento,
  aprovarLancamento,
  desaprovarLancamento,
  excluirLancamento,
  listarLancamentos,
  rejeitarLancamento,
} from '@/services/api/lancamentos'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { useTiposStore } from '@/stores/tipos'
import {
  ROTULO_DIRECAO,
  ROTULO_ORIGEM,
  ROTULO_STATUS,
  type Direcao,
  type FiltrosLancamentos,
  type Lancamento,
  type OrigemLancamento,
  type StatusLancamento,
} from '@/types/lancamento'
import type { DadosAjusteApi } from '@/schemas/ajuste'
import { formatarData, formatarMoeda } from '@/utils/formatar'

const auth = useAuthStore()
const tiposStore = useTiposStore()
const notificacoes = useNotificacoesStore()

const operaLancamentos = computed(() => auth.temPapel('admin', 'revisor'))
const ehAdmin = computed(() => auth.temPapel('admin'))

const { dados, carregando, erro, executar } = useApi(
  listarLancamentos,
  'Não foi possível carregar os lançamentos.',
)
let ultimosFiltros: FiltrosLancamentos = {}

const { filtros, pagina, limpar } = useFilters(
  {
    q: undefined,
    tipo_id: undefined,
    direcao: undefined,
    status: undefined,
    origem: undefined,
    de: undefined,
    ate: undefined,
  } as {
    q: string | undefined
    tipo_id: number | undefined
    direcao: Direcao | undefined
    status: StatusLancamento | undefined
    origem: OrigemLancamento | undefined
    de: string | undefined
    ate: string | undefined
  },
  (atuais, paginaAtual) => {
    ultimosFiltros = { ...atuais, page: paginaAtual }
    void executar(ultimosFiltros)
  },
  { numeros: ['tipo_id'] },
)
const recarregar = () => executar(ultimosFiltros)

onMounted(() => void tiposStore.carregar().catch(() => undefined))

const { ultimaPagina, resumo } = usePagination(computed(() => dados.value?.meta))

// O <select> trabalha com null para "sem filtro"; os filtros usam undefined (sai da URL).
function ligarFiltro<K extends keyof typeof filtros>(chave: K) {
  return computed({
    get: () => filtros[chave] ?? null,
    set: (v) => {
      ;(filtros as Record<string, unknown>)[chave] = v ?? undefined
    },
  })
}
const filtroTipo = ligarFiltro('tipo_id')
const filtroDirecao = ligarFiltro('direcao')
const filtroStatus = ligarFiltro('status')
const filtroOrigem = ligarFiltro('origem')

const opcoesTipo = computed<OpcaoSelect<number>[]>(() =>
  tiposStore.tipos.map((t) => ({ valor: t.id, rotulo: t.nome, grupo: ROTULO_DIRECAO[t.direcao] })),
)
const opcoes = <T extends string>(rotulos: Record<T, string>): OpcaoSelect<T>[] =>
  (Object.keys(rotulos) as T[]).map((valor) => ({ valor, rotulo: rotulos[valor] }))

const colunas = computed<ColunaTabela<Lancamento>[]>(() => [
  {
    chave: 'data_competencia',
    titulo: 'Competência',
    formatar: (l) => formatarData(l.data_competencia),
  },
  { chave: 'descricao', titulo: 'Descrição' },
  { chave: 'tipo', titulo: 'Tipo', formatar: (l) => l.tipo.nome },
  {
    chave: 'valor',
    titulo: 'Valor',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.valor),
  },
  { chave: 'status', titulo: 'Status' },
  { chave: 'origem', titulo: 'Origem', formatar: (l) => ROTULO_ORIGEM[l.origem] },
  ...(operaLancamentos.value
    ? [{ chave: 'acoes', titulo: 'Ações', tituloOculto: true, alinhamento: 'direita' as const }]
    : []),
])

// ---- Ações ----
const emAcao = ref<number | null>(null)

async function executarAcao(
  lancamento: Lancamento,
  acao: () => Promise<unknown>,
  sucesso: string,
): Promise<boolean> {
  emAcao.value = lancamento.id
  try {
    await acao()
    notificacoes.sucesso(sucesso)
    await recarregar()
    return true
  } catch (e) {
    // 409 (já aprovado por outra pessoa, mês fechado) e 422 (rateio ≠ 100) trazem a explicação.
    const campos = extrairErros422(e)
    notificacoes.erro(
      campos ? Object.values(campos).join(' ') : mensagemDoErro(e, 'Não foi possível concluir.'),
    )
    return false
  } finally {
    emAcao.value = null
  }
}

function aprovar(l: Lancamento): void {
  void executarAcao(l, () => aprovarLancamento(l.id), 'Lançamento aprovado.')
}

async function excluir(l: Lancamento): Promise<void> {
  if (window.confirm(`Excluir o rascunho "${l.descricao}"?`)) {
    await executarAcao(l, () => excluirLancamento(l.id), 'Rascunho excluído.')
  }
}

const motivo = ref<{ lancamento: Lancamento; tipo: 'rejeitar' | 'desaprovar' } | null>(null)
const modalMotivoAberto = computed({
  get: () => motivo.value !== null,
  set: (aberto) => {
    if (!aberto) motivo.value = null
  },
})

async function confirmarMotivo(texto: string): Promise<void> {
  if (!motivo.value) return
  const { lancamento, tipo } = motivo.value
  const ok =
    tipo === 'rejeitar'
      ? await executarAcao(
          lancamento,
          () => rejeitarLancamento(lancamento.id, texto),
          'Lançamento rejeitado.',
        )
      : await executarAcao(
          lancamento,
          () => desaprovarLancamento(lancamento.id, texto),
          'Lançamento voltou a rascunho.',
        )
  if (ok) motivo.value = null
}

// ---- Ajuste (mês fechado) ----
const emAjuste = ref<Lancamento | null>(null)
const erroAjuste = ref('')
const modalAjusteAberto = computed({
  get: () => emAjuste.value !== null,
  set: (aberto) => {
    if (!aberto) emAjuste.value = null
  },
})
function abrirAjuste(l: Lancamento): void {
  erroAjuste.value = ''
  emAjuste.value = l
}
async function confirmarAjuste(dados: DadosAjusteApi): Promise<void> {
  if (!emAjuste.value) return
  const original = emAjuste.value
  emAcao.value = original.id
  erroAjuste.value = ''
  try {
    await ajustarLancamento(original.id, dados)
    notificacoes.sucesso(
      'Ajuste criado como rascunho no mês corrente. Ele ainda precisa ser aprovado.',
    )
    emAjuste.value = null
    await recarregar()
  } catch (e) {
    const campos = extrairErros422(e)
    erroAjuste.value = campos
      ? Object.values(campos).join(' ')
      : mensagemDoErro(e, 'Não foi possível criar o ajuste.')
  } finally {
    emAcao.value = null
  }
}

const temFiltro = computed(() => Object.values(filtros).some((v) => v !== undefined && v !== ''))
</script>

<template>
  <section class="flex flex-col gap-4">
    <header class="flex items-center justify-between">
      <h1 class="text-2xl font-semibold text-slate-900">Lançamentos</h1>
      <RouterLink
        v-if="operaLancamentos"
        :to="{ name: 'lancamento-novo' }"
        class="rounded-md bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      >
        Novo lançamento
      </RouterLink>
    </header>

    <form role="search" class="grid gap-3 sm:grid-cols-4" @submit.prevent>
      <BaseInput v-model.trim="filtros.q" label="Buscar na descrição" tipo="search" />
      <BaseSelect v-model="filtroTipo" label="Tipo" vazio="Todos" :opcoes="opcoesTipo" />
      <BaseSelect
        v-model="filtroDirecao"
        label="Direção"
        vazio="Todas"
        :opcoes="opcoes(ROTULO_DIRECAO)"
      />
      <BaseSelect
        v-model="filtroStatus"
        label="Status"
        vazio="Todos"
        :opcoes="opcoes(ROTULO_STATUS)"
      />
      <BaseSelect
        v-model="filtroOrigem"
        label="Origem"
        vazio="Todas"
        :opcoes="opcoes(ROTULO_ORIGEM)"
      />
      <BaseInput v-model="filtros.de" label="Competência de" tipo="date" />
      <BaseInput v-model="filtros.ate" label="Competência até" tipo="date" />
      <div class="flex items-end">
        <button
          v-if="temFiltro"
          type="button"
          class="py-2 text-sm text-blue-700 underline focus-visible:outline-2 focus-visible:outline-blue-600"
          @click="limpar"
        >
          Limpar filtros
        </button>
      </div>
    </form>

    <BaseDataTable
      :colunas="colunas"
      :linhas="dados?.data ?? []"
      legenda="Lista de lançamentos"
      :carregando="carregando && !dados"
      :erro="erro"
      :mensagem-vazio="
        temFiltro ? 'Nenhum lançamento para esses filtros.' : 'Nenhum lançamento cadastrado.'
      "
      @tentar-de-novo="recarregar"
    >
      <template #cell-descricao="{ linha }">
        <span>{{ linha.descricao }}</span>
        <span v-if="linha.rateios.length === 0" class="ml-2">
          <BaseBadge cor="cinza">sem rateio</BaseBadge>
        </span>
      </template>
      <template #cell-status="{ linha }">
        <StatusLancamentoBadge :status="linha.status" />
      </template>
      <template #cell-acoes="{ linha }">
        <div class="flex flex-wrap justify-end gap-3 text-sm" :aria-busy="emAcao === linha.id">
          <template v-if="linha.status === 'RASCUNHO'">
            <RouterLink
              :to="{ name: 'lancamento-editar', params: { id: linha.id } }"
              class="text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
              :aria-label="`Editar ${linha.descricao}`"
            >
              Editar
            </RouterLink>
            <button
              type="button"
              class="font-medium text-green-800 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
              :disabled="emAcao === linha.id"
              :aria-label="`Aprovar ${linha.descricao}`"
              @click="aprovar(linha)"
            >
              Aprovar
            </button>
            <button
              type="button"
              class="text-red-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
              :aria-label="`Rejeitar ${linha.descricao}`"
              @click="motivo = { lancamento: linha, tipo: 'rejeitar' }"
            >
              Rejeitar
            </button>
            <button
              type="button"
              class="text-slate-600 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
              :aria-label="`Excluir ${linha.descricao}`"
              @click="excluir(linha)"
            >
              Excluir
            </button>
          </template>
          <button
            v-else-if="linha.status === 'APROVADO' && linha.mes_fechado"
            type="button"
            class="text-blue-800 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Ajustar ${linha.descricao}`"
            @click="abrirAjuste(linha)"
          >
            Ajustar
          </button>
          <button
            v-else-if="linha.status === 'APROVADO' && ehAdmin"
            type="button"
            class="text-amber-800 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Desaprovar ${linha.descricao}`"
            @click="motivo = { lancamento: linha, tipo: 'desaprovar' }"
          >
            Desaprovar
          </button>
        </div>
      </template>
    </BaseDataTable>

    <BasePaginacao v-if="dados" v-model="pagina" :ultima-pagina="ultimaPagina" :resumo="resumo" />

    <ModalAjuste
      v-model:aberto="modalAjusteAberto"
      :lancamento="emAjuste"
      :enviando="emAcao !== null"
      :erro-api="erroAjuste"
      @confirmar="confirmarAjuste"
    />

    <ModalMotivo
      v-model:aberto="modalMotivoAberto"
      :titulo="motivo?.tipo === 'desaprovar' ? 'Voltar para rascunho' : 'Rejeitar lançamento'"
      :rotulo-confirmar="motivo?.tipo === 'desaprovar' ? 'Desaprovar' : 'Rejeitar'"
      :enviando="emAcao !== null"
      @confirmar="confirmarMotivo"
    />
  </section>
</template>
