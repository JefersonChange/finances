<!--
  O QUE É: detalhe do funcionário: dados cadastrais, atalhos para Custos/Retornos e linha do tempo
    em que ele aparece no rateio (com a parte dele em R$).
  POR QUE EXISTE: [Spec 02 seção 8] ver "quanto se investiu e quanto voltou" de uma pessoa.
    [Invariante I8] Os valores vêm da API (view partes_rateio), nunca de conta feita aqui.
  QUEM USA: rota /funcionarios/:id.
  CONCEITOS:
    - [Vue] useApi duas vezes (cadastro e linha do tempo), cada uma com seus estados.
    - [Spec 10 RN-08] Painel de evolução dos últimos 12 meses (gráfico carregado sob demanda com
      Suspense, ou tabela): components/relatorios/PainelEvolucao.vue.
  VEJA TAMBÉM: backend app/Reports/LinhaDoTempoFuncionario.php.
-->
<script setup lang="ts">
import { computed, onMounted } from 'vue'
import BaseBadge from '@/components/base/BaseBadge.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import PainelEvolucao from '@/components/relatorios/PainelEvolucao.vue'
import { useApi } from '@/composables/useApi'
import { buscarFuncionario, buscarLinhaDoTempo } from '@/services/api/funcionarios'
import { useAuthStore } from '@/stores/auth'
import type { ItemLinhaDoTempo } from '@/types/funcionario'
import { ROTULO_DIRECAO } from '@/types/lancamento'
import {
  formatarData,
  formatarMoeda,
  formatarPercentual,
  mesAtual,
  somarMeses,
} from '@/utils/formatar'

const props = defineProps<{ id: string }>()
const auth = useAuthStore()

const funcionario = useApi(buscarFuncionario, 'Não foi possível carregar o funcionário.')
const linhaDoTempo = useApi(buscarLinhaDoTempo, 'Não foi possível carregar a linha do tempo.')

onMounted(() => {
  void funcionario.executar(Number(props.id))
  void linhaDoTempo.executar(Number(props.id), {})
})

/** A tabela precisa de `id` único por linha. */
const linhas = computed(() =>
  (linhaDoTempo.dados.value ?? []).map((l) => ({ ...l, id: l.lancamento_id })),
)

const colunas: ColunaTabela<ItemLinhaDoTempo & { id: number }>[] = [
  {
    chave: 'data_competencia',
    titulo: 'Competência',
    formatar: (l) => formatarData(l.data_competencia),
  },
  { chave: 'descricao', titulo: 'Descrição' },
  { chave: 'tipo', titulo: 'Tipo' },
  { chave: 'direcao', titulo: 'Direção' },
  {
    chave: 'percentual',
    titulo: 'Parte',
    alinhamento: 'direita',
    formatar: (l) => formatarPercentual(l.percentual),
  },
  {
    chave: 'valor_parte',
    titulo: 'Valor da parte',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.valor_parte),
  },
]
</script>

<template>
  <section class="flex flex-col gap-6">
    <div v-if="funcionario.carregando.value" aria-busy="true" class="flex flex-col gap-2">
      <BaseSkeleton largura="16rem" altura="2rem" />
      <BaseSkeleton largura="24rem" />
    </div>
    <p v-else-if="funcionario.erro.value" role="alert" class="text-red-700">
      {{ funcionario.erro.value }}
    </p>
    <header
      v-else-if="funcionario.dados.value"
      class="flex flex-wrap items-start justify-between gap-4"
    >
      <div>
        <h1 class="text-2xl font-semibold text-slate-900">{{ funcionario.dados.value.nome }}</h1>
        <p class="text-slate-600">
          {{ funcionario.dados.value.cargo }}
          <span v-if="funcionario.dados.value.centro_custo">
            · {{ funcionario.dados.value.centro_custo }}</span
          >
        </p>
        <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
          <dt class="text-slate-500">CPF</dt>
          <dd>{{ funcionario.dados.value.cpf }}</dd>
          <dt class="text-slate-500">Admissão</dt>
          <dd>{{ formatarData(funcionario.dados.value.admitido_em) }}</dd>
          <dt class="text-slate-500">Desligamento</dt>
          <dd>{{ formatarData(funcionario.dados.value.desligado_em) }}</dd>
          <dt class="text-slate-500">Situação</dt>
          <dd>
            <BaseBadge :cor="funcionario.dados.value.ativo ? 'verde' : 'cinza'">
              {{ funcionario.dados.value.ativo ? 'Ativo' : 'Inativo' }}
            </BaseBadge>
          </dd>
        </dl>
      </div>
      <div class="flex flex-wrap gap-2">
        <RouterLink
          :to="{ name: 'funcionario-custos', params: { funcionarioId: props.id } }"
          class="rounded-md border border-slate-300 bg-white px-4 py-2 font-medium text-slate-800 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          Custos
        </RouterLink>
        <RouterLink
          :to="{ name: 'funcionario-retornos', params: { funcionarioId: props.id } }"
          class="rounded-md border border-slate-300 bg-white px-4 py-2 font-medium text-slate-800 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          Retornos
        </RouterLink>
        <RouterLink
          v-if="auth.temPapel('admin')"
          :to="{ name: 'funcionario-editar', params: { id: props.id } }"
          class="rounded-md border border-slate-300 bg-white px-4 py-2 font-medium text-slate-800 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          Editar
        </RouterLink>
      </div>
    </header>

    <PainelEvolucao
      :funcionario-id="Number(props.id)"
      :de="somarMeses(mesAtual(), -11)"
      :ate="mesAtual()"
      titulo="Evolução (últimos 12 meses)"
    />

    <div>
      <h2 class="mb-2 text-lg font-semibold text-slate-900">
        Linha do tempo (lançamentos aprovados)
      </h2>
      <BaseDataTable
        :colunas="colunas"
        :linhas="linhas"
        legenda="Lançamentos aprovados em que o funcionário aparece no rateio"
        :carregando="linhaDoTempo.carregando.value"
        :erro="linhaDoTempo.erro.value"
        mensagem-vazio="Nenhum lançamento aprovado para este funcionário."
        @tentar-de-novo="linhaDoTempo.executar(Number(props.id), {})"
      >
        <template #cell-direcao="{ linha }">
          <BaseBadge :cor="linha.direcao === 'RETORNO' ? 'verde' : 'amarelo'">
            {{ ROTULO_DIRECAO[linha.direcao] }}
          </BaseBadge>
        </template>
      </BaseDataTable>
    </div>
  </section>
</template>
