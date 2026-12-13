<!--
  O QUE É: tela de Relatórios: filtros (período, funcionário, base de data), tabelas por
    funcionário/mês, por tipo e ranking, exportação CSV, selo dos meses fechados e "Fechar mês".
  POR QUE EXISTE: [Spec 10 seção 8]. Todos os papéis veem; só admin fecha mês.
  QUEM USA: rota /relatorios.
  CONCEITOS:
    - [Vue] useFilters: os filtros ficam na URL (dá para mandar o link de um relatório).
    - [ADR 5] as três tabelas e o CSV usam as MESMAS consultas do backend; nada é somado aqui.
    - [Spec 10 RN-02] o cabeçalho sempre diz a base ("Por competência"/"Por data de pagamento") e,
      na base de pagamento, quantos lançamentos ficaram de fora.
  VEJA TAMBÉM: services/api/relatorios.ts, components/relatorios/ModalFecharMes.vue.
-->
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import ModalFecharMes from '@/components/relatorios/ModalFecharMes.vue'
import SeloFechado from '@/components/relatorios/SeloFechado.vue'
import { useApi } from '@/composables/useApi'
import { useFilters } from '@/composables/useFilters'
import { mensagemDoErro } from '@/services/api/erros'
import { listarFuncionarios } from '@/services/api/funcionarios'
import {
  baixarCsv,
  buscarRanking,
  buscarResumo,
  buscarTotaisPorTipo,
  listarPeriodosFechados,
  type RelatorioCsv,
} from '@/services/api/relatorios'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { ROTULO_DIRECAO } from '@/types/lancamento'
import type {
  BaseData,
  FiltrosRelatorio,
  LinhaRanking,
  LinhaResumo,
  LinhaTotalTipo,
  PeriodoFechado,
} from '@/types/relatorio'
import {
  formatarCompetencia,
  formatarMoeda,
  formatarRoi,
  mesAtual,
  somarMeses,
} from '@/utils/formatar'

const auth = useAuthStore()
const notificacoes = useNotificacoesStore()
const ehAdmin = computed(() => auth.temPapel('admin'))

const resumo = useApi(buscarResumo, 'Não foi possível carregar o resumo.')
const totais = useApi(buscarTotaisPorTipo, 'Não foi possível carregar os totais por tipo.')
const ranking = useApi(buscarRanking, 'Não foi possível carregar o ranking.')
let ultimos: FiltrosRelatorio = {}

function carregar(filtros: FiltrosRelatorio): void {
  ultimos = filtros
  void resumo.executar(filtros)
  void totais.executar(filtros)
  void ranking.executar(filtros)
}

// [Vue] useFilters: ver cabeçalho. Padrão: últimos 3 meses.
const { filtros } = useFilters(
  {
    de: somarMeses(mesAtual(), -2),
    ate: mesAtual(),
    funcionario_id: undefined,
    base: 'competencia',
  } as { de: string; ate: string; funcionario_id: number | undefined; base: BaseData },
  (atuais) => {
    if (/^\d{4}-\d{2}$/.test(atuais.de) && /^\d{4}-\d{2}$/.test(atuais.ate)) carregar({ ...atuais })
  },
  { numeros: ['funcionario_id'] },
)

const filtroFuncionario = computed({
  get: () => filtros.funcionario_id ?? null,
  set: (v: number | null) => {
    filtros.funcionario_id = v ?? undefined
  },
})
const filtroBase = computed({
  get: () => filtros.base,
  set: (v: BaseData | null) => {
    filtros.base = v ?? 'competencia'
  },
})

const opcoesFuncionario = ref<OpcaoSelect<number>[]>([])
const periodos = ref<PeriodoFechado[]>([])
async function carregarPeriodos(): Promise<void> {
  periodos.value = await listarPeriodosFechados().catch(() => [])
}
onMounted(async () => {
  void carregarPeriodos()
  const lista = await listarFuncionarios({ per_page: 100 }).catch(() => null)
  opcoesFuncionario.value = (lista?.data ?? []).map((f) => ({ valor: f.id, rotulo: f.nome }))
})

const opcoesBase: OpcaoSelect<BaseData>[] = [
  { valor: 'competencia', rotulo: 'Por competência' },
  { valor: 'pagamento', rotulo: 'Por data de pagamento' },
]

const meta = computed(() => resumo.dados.value?.meta)
const hashDoMes = (mes: string) =>
  periodos.value.find((p) => p.competencia === mes)?.snapshot_hash ?? null

const colunasResumo: ColunaTabela<LinhaResumo>[] = [
  { chave: 'mes', titulo: 'Mês', formatar: (l) => formatarCompetencia(l.mes) },
  { chave: 'funcionario', titulo: 'Funcionário' },
  {
    chave: 'investimento',
    titulo: 'Investimento',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.investimento),
  },
  {
    chave: 'retorno',
    titulo: 'Retorno',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.retorno),
  },
  {
    chave: 'saldo',
    titulo: 'Saldo',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.saldo),
  },
  { chave: 'roi', titulo: 'ROI', alinhamento: 'direita', formatar: (l) => formatarRoi(l.roi) },
]
const colunasTotais: ColunaTabela<LinhaTotalTipo>[] = [
  { chave: 'tipo', titulo: 'Tipo' },
  { chave: 'direcao', titulo: 'Direção', formatar: (l) => ROTULO_DIRECAO[l.direcao] },
  { chave: 'quantidade', titulo: 'Lançamentos', alinhamento: 'direita' },
  {
    chave: 'total',
    titulo: 'Total',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.total),
  },
]
const colunasRanking: ColunaTabela<LinhaRanking>[] = [
  { chave: 'posicao', titulo: '#' },
  { chave: 'funcionario', titulo: 'Funcionário' },
  {
    chave: 'investimento',
    titulo: 'Investimento',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.investimento),
  },
  {
    chave: 'retorno',
    titulo: 'Retorno',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.retorno),
  },
  {
    chave: 'saldo',
    titulo: 'Saldo',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.saldo),
  },
  { chave: 'roi', titulo: 'ROI', alinhamento: 'direita', formatar: (l) => formatarRoi(l.roi) },
]

const baixando = ref<RelatorioCsv | null>(null)
async function exportar(relatorio: RelatorioCsv): Promise<void> {
  baixando.value = relatorio
  try {
    await baixarCsv(relatorio, ultimos)
  } catch (e) {
    notificacoes.erro(mensagemDoErro(e, 'Não foi possível exportar o CSV.'))
  } finally {
    baixando.value = null
  }
}

// ---- Fechar mês (só admin) ----
const mesParaFechar = ref(somarMeses(mesAtual(), -1))
const modalFechar = ref(false)
function aoFechar(periodo: PeriodoFechado): void {
  notificacoes.sucesso(`${formatarCompetencia(periodo.competencia)} fechado.`)
  void carregarPeriodos()
  carregar(ultimos)
}
</script>

<template>
  <section class="flex flex-col gap-6">
    <header class="flex flex-wrap items-center justify-between gap-2">
      <h1 class="text-2xl font-semibold text-slate-900">Relatórios</h1>
      <p v-if="meta" class="text-sm text-slate-600" aria-live="polite">
        <strong>{{ meta.base_descricao }}</strong> · {{ formatarCompetencia(meta.de) }} a
        {{ formatarCompetencia(meta.ate) }}
        <span v-if="meta.sem_data_pagamento > 0">
          · {{ meta.sem_data_pagamento }} lançamento(s) sem data de pagamento ficaram de fora
        </span>
      </p>
    </header>

    <form role="search" class="grid gap-3 sm:grid-cols-4" @submit.prevent>
      <BaseInput v-model="filtros.de" label="De (mês)" tipo="month" />
      <BaseInput v-model="filtros.ate" label="Até (mês)" tipo="month" />
      <BaseSelect
        v-model="filtroFuncionario"
        label="Funcionário"
        vazio="Todos"
        :opcoes="opcoesFuncionario"
      />
      <BaseSelect v-model="filtroBase" label="Base de data" :opcoes="opcoesBase" />
    </form>

    <div v-if="meta?.meses_fechados.length" class="flex flex-wrap items-center gap-3 text-sm">
      <span class="text-slate-600">Meses fechados no período:</span>
      <span
        v-for="m in meta.meses_fechados"
        :key="m.competencia"
        class="inline-flex items-center gap-1"
      >
        {{ formatarCompetencia(m.competencia) }} <SeloFechado :hash="m.snapshot_hash" />
      </span>
    </div>

    <section aria-labelledby="titulo-resumo" class="flex flex-col gap-2">
      <div class="flex items-center justify-between">
        <h2 id="titulo-resumo" class="font-semibold text-slate-900">Por funcionário e mês</h2>
        <BaseButton
          variante="secundario"
          :carregando="baixando === 'resumo'"
          @click="exportar('resumo')"
          >Exportar CSV</BaseButton
        >
      </div>
      <BaseDataTable
        :colunas="colunasResumo"
        :chave-linha="(l) => `${l.mes}-${l.funcionario_id}`"
        :linhas="resumo.dados.value?.data ?? []"
        legenda="Investimento, retorno, saldo e ROI por funcionário e mês"
        :carregando="resumo.carregando.value && !resumo.dados.value"
        :erro="resumo.erro.value"
        mensagem-vazio="Nenhum lançamento aprovado no período."
        @tentar-de-novo="carregar(ultimos)"
      >
        <template #cell-mes="{ linha }">
          {{ formatarCompetencia(linha.mes) }}
          <SeloFechado v-if="hashDoMes(linha.mes)" :hash="hashDoMes(linha.mes)" />
        </template>
      </BaseDataTable>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
      <section aria-labelledby="titulo-totais" class="flex flex-col gap-2">
        <div class="flex items-center justify-between">
          <h2 id="titulo-totais" class="font-semibold text-slate-900">Por tipo</h2>
          <BaseButton
            variante="secundario"
            :carregando="baixando === 'totais-por-tipo'"
            @click="exportar('totais-por-tipo')"
            >Exportar CSV</BaseButton
          >
        </div>
        <BaseDataTable
          :colunas="colunasTotais"
          :chave-linha="(l) => l.tipo_id"
          :linhas="totais.dados.value?.data ?? []"
          legenda="Total aprovado por tipo de lançamento"
          :carregando="totais.carregando.value && !totais.dados.value"
          :erro="totais.erro.value"
          mensagem-vazio="Nenhum lançamento aprovado no período."
          @tentar-de-novo="carregar(ultimos)"
        />
      </section>
      <section aria-labelledby="titulo-ranking-rel" class="flex flex-col gap-2">
        <div class="flex items-center justify-between">
          <h2 id="titulo-ranking-rel" class="font-semibold text-slate-900">Ranking de ROI</h2>
          <BaseButton
            variante="secundario"
            :carregando="baixando === 'ranking'"
            @click="exportar('ranking')"
            >Exportar CSV</BaseButton
          >
        </div>
        <BaseDataTable
          :colunas="colunasRanking"
          :chave-linha="(l) => l.funcionario_id"
          :linhas="ranking.dados.value?.data ?? []"
          legenda="Funcionários ordenados por ROI no período"
          :carregando="ranking.carregando.value && !ranking.dados.value"
          :erro="ranking.erro.value"
          mensagem-vazio="Nenhum lançamento aprovado no período."
          @tentar-de-novo="carregar(ultimos)"
        />
      </section>
    </div>

    <section
      v-if="ehAdmin"
      aria-labelledby="titulo-fechar"
      class="rounded-lg border border-slate-200 bg-white p-4"
    >
      <h2 id="titulo-fechar" class="font-semibold text-slate-900">Fechar mês</h2>
      <p class="mt-1 text-sm text-slate-600">
        Só meses que já terminaram, sem rascunhos nem documentos pendentes. Mês fechado não reabre.
      </p>
      <div class="mt-3 flex flex-wrap items-end gap-3">
        <div class="w-48">
          <BaseInput v-model="mesParaFechar" label="Mês a fechar" tipo="month" />
        </div>
        <BaseButton
          variante="perigo"
          :desabilitado="!/^\d{4}-\d{2}$/.test(mesParaFechar)"
          @click="modalFechar = true"
        >
          Fechar mês…
        </BaseButton>
      </div>
      <ul v-if="periodos.length" class="mt-4 flex flex-wrap gap-3 text-sm">
        <li v-for="p in periodos" :key="p.competencia" class="inline-flex items-center gap-1">
          {{ formatarCompetencia(p.competencia) }} <SeloFechado :hash="p.snapshot_hash" />
        </li>
      </ul>
    </section>

    <ModalFecharMes v-model:aberto="modalFechar" :competencia="mesParaFechar" @fechado="aoFechar" />
  </section>
</template>
