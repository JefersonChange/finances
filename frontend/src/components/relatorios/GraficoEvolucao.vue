<!--
  O QUE É: gráfico de linhas da evolução mensal (investimento × retorno) de um funcionário.
  POR QUE EXISTE: [Spec 10 seção 8] "gráfico de evolução (vue-chartjs, assíncrono com Suspense)".
  QUEM USA: PainelEvolucao (que o carrega com defineAsyncComponent dentro de <Suspense>).
  CONCEITOS:
    - [Vue] async setup (top-level await): Chart.js (~70 kB) só é baixado quando o gráfico aparece
      pela primeira vez; enquanto isso o <Suspense> do pai mostra o fallback.
    - [Invariante I5] os pontos vão para o Chart.js em CENTAVOS inteiros; só o texto do eixo e do
      tooltip divide por 100, via formatarCentavos (Intl).
    - Chart.js usa "tree shaking": registramos só as peças usadas (linha, eixos, tooltip, legenda).
  VEJA TAMBÉM: PainelEvolucao.vue (tabela alternativa acessível).
-->
<script setup lang="ts">
import { computed } from 'vue'
import type { PontoEvolucao } from '@/types/relatorio'
import { centavos, decimalParaCentavos } from '@/utils/dinheiro'
import { formatarCentavos, formatarCompetencia } from '@/utils/formatar'

const props = defineProps<{ pontos: PontoEvolucao[] }>()

// [Vue] top-level await: ver cabeçalho.
const [chart, { Line }] = await Promise.all([import('chart.js'), import('vue-chartjs')])
chart.Chart.register(
  chart.LineElement,
  chart.PointElement,
  chart.LinearScale,
  chart.CategoryScale,
  chart.Tooltip,
  chart.Legend,
)

const dados = computed(() => ({
  labels: props.pontos.map((p) => formatarCompetencia(p.mes)),
  datasets: [
    {
      label: 'Investimento',
      data: props.pontos.map((p) => decimalParaCentavos(p.investimento)),
      borderColor: '#b91c1c',
      backgroundColor: '#b91c1c',
    },
    {
      label: 'Retorno',
      data: props.pontos.map((p) => decimalParaCentavos(p.retorno)),
      borderColor: '#15803d',
      backgroundColor: '#15803d',
    },
  ],
}))

const opcoes = {
  responsive: true,
  maintainAspectRatio: false,
  scales: {
    y: { ticks: { callback: (v: string | number) => formatarCentavos(centavos(Number(v))) } },
  },
  plugins: {
    tooltip: {
      callbacks: {
        label: (ctx: { dataset: { label?: string }; parsed: { y: number | null } }) =>
          `${ctx.dataset.label ?? ''}: ${formatarCentavos(centavos(ctx.parsed.y ?? 0))}`,
      },
    },
  },
}
</script>

<template>
  <div class="h-64" role="img" aria-label="Gráfico de investimento e retorno por mês">
    <Line :data="dados" :options="opcoes" />
  </div>
</template>
