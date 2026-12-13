<!--
  O QUE É: detalhe do item: dados cadastrais, atalhos para Custos/Retornos, evolução mensal e linha
    do tempo dos lançamentos aprovados.
  POR QUE EXISTE: [Spec 02 seção 8] ver "quanto se gastou e quanto voltou" de um item (cartão,
    curso, carro...). [Invariante I8] Os valores vêm da API (SQL), nunca de conta feita aqui.
  QUEM USA: rota /itens/:id.
  CONCEITOS:
    - [Vue] useApi duas vezes (cadastro e linha do tempo), cada uma com seus estados.
    - [Spec 10 RN-08] Painel de evolução dos últimos 12 meses (gráfico carregado sob demanda com
      Suspense, ou tabela): components/relatorios/PainelEvolucao.vue.
    - [Decisão] ADR 12: o lançamento conta inteiro para o item; não há mais "parte" nem percentual.
  VEJA TAMBÉM: backend app/Reports/LinhaDoTempoItem.php.
-->
<script setup lang="ts">
import { computed, onMounted } from 'vue'
import BaseBadge from '@/components/base/BaseBadge.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import PainelEvolucao from '@/components/relatorios/PainelEvolucao.vue'
import { useApi } from '@/composables/useApi'
import { buscarItem, buscarLinhaDoTempo } from '@/services/api/itens'
import { useAuthStore } from '@/stores/auth'
import type { EntradaLinhaDoTempo } from '@/types/item'
import { ROTULO_DIRECAO } from '@/types/lancamento'
import { formatarData, formatarMoeda, mesAtual, somarMeses } from '@/utils/formatar'

const props = defineProps<{ id: string }>()
const auth = useAuthStore()

const item = useApi(buscarItem, 'Não foi possível carregar o item.')
const linhaDoTempo = useApi(buscarLinhaDoTempo, 'Não foi possível carregar a linha do tempo.')

onMounted(() => {
  void item.executar(Number(props.id))
  void linhaDoTempo.executar(Number(props.id), {})
})

/** A tabela precisa de `id` único por linha. */
const linhas = computed(() =>
  (linhaDoTempo.dados.value ?? []).map((l) => ({ ...l, id: l.lancamento_id })),
)

const colunas: ColunaTabela<EntradaLinhaDoTempo & { id: number }>[] = [
  {
    chave: 'data_competencia',
    titulo: 'Competência',
    formatar: (l) => formatarData(l.data_competencia),
  },
  { chave: 'descricao', titulo: 'Descrição' },
  { chave: 'tipo', titulo: 'Tipo' },
  { chave: 'direcao', titulo: 'Direção' },
  {
    chave: 'valor',
    titulo: 'Valor',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.valor),
  },
]
</script>

<template>
  <section class="flex flex-col gap-6">
    <div v-if="item.carregando.value" aria-busy="true" class="flex flex-col gap-2">
      <BaseSkeleton largura="16rem" altura="2rem" />
      <BaseSkeleton largura="24rem" />
    </div>
    <p v-else-if="item.erro.value" role="alert" class="text-red-700">
      {{ item.erro.value }}
    </p>
    <header v-else-if="item.dados.value" class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="flex items-center gap-3 text-2xl font-semibold text-slate-900">
          {{ item.dados.value.nome }}
          <BaseBadge :cor="item.dados.value.ativo ? 'verde' : 'cinza'">
            {{ item.dados.value.ativo ? 'Ativo' : 'Inativo' }}
          </BaseBadge>
        </h1>
        <p v-if="item.dados.value.descricao" class="mt-1 text-slate-600">
          {{ item.dados.value.descricao }}
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <RouterLink
          :to="{ name: 'item-custos', params: { itemId: props.id } }"
          class="rounded-md border border-slate-300 bg-white px-4 py-2 font-medium text-slate-800 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          Custos
        </RouterLink>
        <RouterLink
          :to="{ name: 'item-retornos', params: { itemId: props.id } }"
          class="rounded-md border border-slate-300 bg-white px-4 py-2 font-medium text-slate-800 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          Retornos
        </RouterLink>
        <RouterLink
          v-if="auth.temPapel('admin')"
          :to="{ name: 'item-editar', params: { id: props.id } }"
          class="rounded-md border border-slate-300 bg-white px-4 py-2 font-medium text-slate-800 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          Editar
        </RouterLink>
      </div>
    </header>

    <PainelEvolucao
      :item-id="Number(props.id)"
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
        legenda="Lançamentos aprovados do item"
        :carregando="linhaDoTempo.carregando.value"
        :erro="linhaDoTempo.erro.value"
        mensagem-vazio="Nenhum lançamento aprovado para este item."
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
