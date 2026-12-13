<!--
  O QUE É: painel "Evolução" de um funcionário: gráfico (carregado sob demanda) ou tabela.
  POR QUE EXISTE: [Spec 10 seção 8] gráfico com "tabela alternativa acessível (botão ver como
    tabela)": quem usa leitor de tela, ou só quer os números, lê a tabela com os mesmos dados.
  QUEM USA: DashboardView, FuncionarioDetalheView.
  CONCEITOS:
    - [Vue] defineAsyncComponent + Suspense: o GraficoEvolucao (e o Chart.js) só é baixado na
      primeira vez que aparece; o slot #fallback mostra um skeleton enquanto isso.
    - Os números da tabela e do gráfico são os MESMOS pontos da API (ADR 5).
  VEJA TAMBÉM: GraficoEvolucao.vue, composables/useEvolucao.ts.
-->
<script setup lang="ts">
import { computed, defineAsyncComponent, onErrorCaptured, ref } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import { useEvolucao } from '@/composables/useEvolucao'
import type { PontoEvolucao } from '@/types/relatorio'
import { formatarCompetencia, formatarMoeda, formatarRoi } from '@/utils/formatar'

const props = defineProps<{
  funcionarioId: number | null
  de: string
  ate: string
  titulo?: string
}>()

// [Vue] defineAsyncComponent: ver cabeçalho.
const GraficoEvolucao = defineAsyncComponent(() => import('./GraficoEvolucao.vue'))

const { dados, carregando, erro, executar } = useEvolucao(
  () => props.funcionarioId,
  () => props.de,
  () => props.ate,
)
const comoTabela = ref(false)
/** Se o Chart.js falhar (ex.: headless sem canvas), a ficha do funcionário não pode cair inteira. */
const graficoIndisponivel = ref(false)
onErrorCaptured(() => {
  graficoIndisponivel.value = true
  return false
})
const pontos = computed(() => dados.value?.data ?? [])

const colunas: ColunaTabela<PontoEvolucao>[] = [
  { chave: 'mes', titulo: 'Mês', formatar: (p) => formatarCompetencia(p.mes) },
  {
    chave: 'investimento',
    titulo: 'Investimento',
    alinhamento: 'direita',
    formatar: (p) => formatarMoeda(p.investimento),
  },
  {
    chave: 'retorno',
    titulo: 'Retorno',
    alinhamento: 'direita',
    formatar: (p) => formatarMoeda(p.retorno),
  },
  {
    chave: 'saldo',
    titulo: 'Saldo',
    alinhamento: 'direita',
    formatar: (p) => formatarMoeda(p.saldo),
  },
  { chave: 'roi', titulo: 'ROI', alinhamento: 'direita', formatar: (p) => formatarRoi(p.roi) },
]

function tentarDeNovo(): void {
  if (props.funcionarioId !== null)
    void executar(props.funcionarioId, { de: props.de, ate: props.ate })
}
</script>

<template>
  <section
    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
    aria-labelledby="titulo-evolucao"
  >
    <header class="mb-3 flex items-center justify-between gap-2">
      <h2 id="titulo-evolucao" class="font-semibold text-slate-900">
        {{ props.titulo ?? 'Evolução' }}
      </h2>
      <BaseButton
        variante="secundario"
        :aria-pressed="comoTabela"
        @click="comoTabela = !comoTabela"
      >
        {{ comoTabela ? 'Ver como gráfico' : 'Ver como tabela' }}
      </BaseButton>
    </header>

    <p v-if="props.funcionarioId === null" class="text-sm text-slate-600">
      Escolha um funcionário para ver a evolução.
    </p>
    <BaseDataTable
      v-else-if="comoTabela || erro || graficoIndisponivel"
      :colunas="colunas"
      :chave-linha="(p) => p.mes"
      :linhas="pontos"
      legenda="Evolução mensal"
      :carregando="carregando && !dados"
      :erro="erro"
      @tentar-de-novo="tentarDeNovo"
    />
    <BaseSkeleton v-else-if="!dados" altura="16rem" />
    <!-- [Vue] Suspense: espera o top-level await do GraficoEvolucao (download do Chart.js). -->
    <Suspense v-else>
      <GraficoEvolucao :pontos="pontos" />
      <template #fallback>
        <BaseSkeleton altura="16rem" />
      </template>
    </Suspense>
  </section>
</template>
