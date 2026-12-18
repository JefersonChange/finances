<!--
  O QUE É: gráfico de linhas da evolução mensal (investimento × retorno) de um item.
  POR QUE EXISTE: [Spec 10 seção 8] "gráfico de evolução (Apache ECharts, echarts, assíncrono com Suspense)".
  QUEM USA: PainelEvolucao (que o carrega com defineAsyncComponent dentro de <Suspense>).
  CONCEITOS:
    - [Vue] async setup (top-level await): o ECharts só é baixado quando o gráfico aparece
      pela primeira vez; enquanto isso o <Suspense> do pai mostra o fallback.
    - [Decisão](../../../../docs/adr/0014-graficos-apache-echarts.md): Apache ECharts no lugar de vue-chartjs.
    - [Invariante I5] os pontos vão para o ECharts em CENTAVOS inteiros; só o texto do eixo e da
      dica divide por 100, via formatarCentavos (Intl). A marca do eixo pode não cair num inteiro
      (a biblioteca escolhe a escala); o arredondamento vale só para esse texto.
    - Registro só das peças usadas (linha, grade, legenda, dica, canvas), para não baixar o pacote inteiro.
  VEJA TAMBÉM: PainelEvolucao.vue (tabela alternativa acessível).
-->
<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { ECharts } from 'echarts/core'
import type { PontoEvolucao } from '@/types/relatorio'
import { centavos, decimalParaCentavos } from '@/utils/dinheiro'
import { formatarCentavos, formatarCompetencia } from '@/utils/formatar'

const props = defineProps<{ pontos: PontoEvolucao[] }>()

const host = ref<HTMLDivElement | null>(null)
let grafico: ECharts | null = null
let observador: ResizeObserver | null = null

// [Vue] top-level await: ver cabeçalho. O Suspense do pai espera este import.
const [nucleo, { LineChart }, { GridComponent, TooltipComponent, LegendComponent }, { CanvasRenderer }] =
  await Promise.all([
    import('echarts/core'),
    import('echarts/charts'),
    import('echarts/components'),
    import('echarts/renderers'),
  ])

nucleo.use([LineChart, GridComponent, TooltipComponent, LegendComponent, CanvasRenderer])

/** Texto de eixo ou dica. O dado da série permanece inteiro; aqui só se lê o número. */
function textoCentavos(valor: unknown): string {
  const numero = typeof valor === 'number' ? valor : Number(valor)
  const inteiro = Number.isFinite(numero) ? Math.round(numero) : 0
  return formatarCentavos(centavos(inteiro))
}

function opcao() {
  return {
    legend: {},
    tooltip: {
      trigger: 'axis' as const,
      valueFormatter: (valor: unknown) => textoCentavos(Array.isArray(valor) ? valor[0] : valor),
    },
    grid: { left: 8, right: 16, top: 32, bottom: 8, containLabel: true },
    xAxis: {
      type: 'category' as const,
      data: props.pontos.map((p) => formatarCompetencia(p.mes)),
    },
    yAxis: {
      type: 'value' as const,
      axisLabel: { formatter: (valor: number) => textoCentavos(valor) },
    },
    series: [
      {
        name: 'Investimento',
        type: 'line' as const,
        data: props.pontos.map((p) => decimalParaCentavos(p.investimento)),
        itemStyle: { color: '#b91c1c' },
        lineStyle: { color: '#b91c1c' },
      },
      {
        name: 'Retorno',
        type: 'line' as const,
        data: props.pontos.map((p) => decimalParaCentavos(p.retorno)),
        itemStyle: { color: '#15803d' },
        lineStyle: { color: '#15803d' },
      },
    ],
  }
}

function desenhar(): void {
  if (!host.value) return
  grafico ??= nucleo.init(host.value)
  grafico.setOption(opcao())
}

onMounted(() => {
  desenhar()
  if (!host.value) return
  observador = new ResizeObserver(() => grafico?.resize())
  observador.observe(host.value)
})

watch(
  () => props.pontos,
  () => desenhar(),
)

onBeforeUnmount(() => {
  observador?.disconnect()
  grafico?.dispose()
  grafico = null
})
</script>

<template>
  <div ref="host" class="h-64" role="img" aria-label="Gráfico de investimento e retorno por mês" />
</template>
