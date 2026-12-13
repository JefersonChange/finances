<!--
  O QUE É: Dashboard (página inicial): os 4 cards do mês, pendências, taxa de correção humana,
    ranking de ROI (top 10) e a evolução de um funcionário.
  POR QUE EXISTE: [Spec 10 RN-11, seção 8] a primeira coisa que alguém vê ao entrar: "como está o
    mês e o que está esperando por mim".
  QUEM USA: rota "/" (nome `inicio`).
  CONCEITOS:
    - [ADR 5] todos os números vêm prontos de GET /dashboard; a tela só formata.
    - [Vue] watch no mês: trocar o mês busca de novo.
    - ROI null → "—" com a dica "sem investimento no período" (RN-05).
  VEJA TAMBÉM: backend/app/Reports/IndicadoresDashboard.php, components/relatorios/.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import CardIndicador from '@/components/relatorios/CardIndicador.vue'
import PainelEvolucao from '@/components/relatorios/PainelEvolucao.vue'
import SeloFechado from '@/components/relatorios/SeloFechado.vue'
import { useApi } from '@/composables/useApi'
import { buscarDashboard } from '@/services/api/relatorios'
import { useAuthStore } from '@/stores/auth'
import type { LinhaRanking } from '@/types/relatorio'
import { decimalParaCentavos } from '@/utils/dinheiro'
import {
  formatarCompetencia,
  formatarMoeda,
  formatarRoi,
  mesAtual,
  somarMeses,
} from '@/utils/formatar'

const auth = useAuthStore()
const mes = ref(mesAtual())
const { dados, carregando, erro, executar } = useApi(
  buscarDashboard,
  'Não foi possível carregar o Dashboard.',
)

// [Vue] watch: ver cabeçalho.
watch(
  mes,
  (novo) => {
    if (/^\d{4}-\d{2}$/.test(novo)) void executar(novo)
  },
  { immediate: true },
)

const funcionarioEvolucao = ref<number | null>(null)
watch(dados, (d) => {
  if (funcionarioEvolucao.value === null && d?.ranking[0])
    funcionarioEvolucao.value = d.ranking[0].funcionario_id
})
const nomeEvolucao = computed(
  () =>
    dados.value?.ranking.find((r) => r.funcionario_id === funcionarioEvolucao.value)?.funcionario,
)

const tom = (decimal: string) => {
  const c = decimalParaCentavos(decimal)
  return c > 0 ? 'positivo' : c < 0 ? 'negativo' : 'neutro'
}

const colunasRanking: ColunaTabela<LinhaRanking>[] = [
  { chave: 'posicao', titulo: '#' },
  { chave: 'funcionario', titulo: 'Funcionário' },
  {
    chave: 'saldo',
    titulo: 'Saldo',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.saldo),
  },
  { chave: 'roi', titulo: 'ROI', alinhamento: 'direita', formatar: (l) => formatarRoi(l.roi) },
]

const taxaGeral = computed(() => {
  const t = dados.value?.taxa_correcao.geral
  return t ? formatarRoi(t.taxa) : '—'
})
</script>

<template>
  <section class="flex flex-col gap-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-semibold text-slate-900">Olá, {{ auth.usuario?.name }}</h1>
        <p class="text-slate-600">
          {{ formatarCompetencia(mes) }} · Por competência
          <SeloFechado v-if="dados?.fechado" class="ml-2" />
        </p>
      </div>
      <div class="w-48">
        <BaseInput v-model="mes" label="Mês" tipo="month" />
      </div>
    </header>

    <p v-if="erro" role="alert" class="rounded-md bg-red-50 p-3 text-red-800">
      {{ erro }}
      <button type="button" class="ml-2 underline" @click="executar(mes)">Tentar de novo</button>
    </p>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" :aria-busy="carregando">
      <CardIndicador
        rotulo="Investimento"
        :valor="dados ? formatarMoeda(dados.investimento) : '…'"
      />
      <CardIndicador rotulo="Retorno" :valor="dados ? formatarMoeda(dados.retorno) : '…'" />
      <CardIndicador
        rotulo="Saldo"
        :valor="dados ? formatarMoeda(dados.saldo) : '…'"
        :tom="dados ? tom(dados.saldo) : 'neutro'"
      />
      <CardIndicador
        rotulo="ROI"
        :valor="dados ? formatarRoi(dados.roi) : '…'"
        :dica="
          dados && dados.roi === null
            ? 'Sem investimento no período'
            : '(retorno − investimento) ÷ investimento'
        "
      />
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
      <CardIndicador
        rotulo="Documentos aguardando revisão"
        :valor="String(dados?.documentos_pendentes ?? '…')"
        dica="Inclui os que falharam na extração"
      >
        <template #rodape>
          <RouterLink
            :to="{ name: 'documentos' }"
            class="mt-2 inline-block text-sm text-blue-700 underline"
            >Abrir a fila</RouterLink
          >
        </template>
      </CardIndicador>
      <CardIndicador
        rotulo="Rascunhos pendentes"
        :valor="String(dados?.rascunhos_pendentes ?? '…')"
      >
        <template #rodape>
          <RouterLink
            :to="{ name: 'lancamentos', query: { status: 'RASCUNHO' } }"
            class="mt-2 inline-block text-sm text-blue-700 underline"
            >Ver rascunhos</RouterLink
          >
        </template>
      </CardIndicador>
      <CardIndicador
        :rotulo="`Taxa de correção (últimos ${dados?.taxa_correcao.dias ?? 30} dias)`"
        :valor="taxaGeral"
        :dica="
          dados
            ? `${dados.taxa_correcao.geral.corrigidos} de ${dados.taxa_correcao.geral.extraidos} campos extraídos foram corrigidos pelo revisor`
            : undefined
        "
      />
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
      <section aria-labelledby="titulo-ranking">
        <h2 id="titulo-ranking" class="mb-2 font-semibold text-slate-900">
          Ranking de ROI do mês (top 10)
        </h2>
        <BaseDataTable
          :colunas="colunasRanking"
          :chave-linha="(l) => l.funcionario_id"
          :linhas="dados?.ranking ?? []"
          legenda="Ranking de ROI do mês"
          :carregando="carregando && !dados"
          mensagem-vazio="Nenhum lançamento aprovado no período."
        >
          <template #cell-funcionario="{ linha }">
            <button
              type="button"
              class="text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
              :aria-pressed="funcionarioEvolucao === linha.funcionario_id"
              @click="funcionarioEvolucao = linha.funcionario_id"
            >
              {{ linha.funcionario }}
            </button>
          </template>
        </BaseDataTable>
      </section>
      <PainelEvolucao
        :funcionario-id="funcionarioEvolucao"
        :de="somarMeses(mes, -11)"
        :ate="mes"
        :titulo="nomeEvolucao ? `Evolução de ${nomeEvolucao} (12 meses)` : 'Evolução (12 meses)'"
      />
    </div>
  </section>
</template>
