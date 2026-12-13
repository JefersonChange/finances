<!--
  O QUE É: tabela das lacunas do MCP (perguntas que o modelo não conseguiu responder), com filtro
    por período e paginação.
  POR QUE EXISTE: [Spec 12 seção 8] o admin acompanha o que falta no MCP (nova tool, busca textual
    ou RAG, Spec 15). As perguntas chegam mascaradas: CPF/CNPJ aparecem como [CPF]/[CNPJ] (I9).
  QUEM USA: ConfiguracoesMcpView, só para admin (a API devolve 403 para os outros papéis).
  CONCEITOS:
    - [Vue] Componente separado montado com v-if: os filtros na URL e a chamada à API só existem
      quando quem vê é admin. Para os outros papéis este componente nem é criado.
    - useFilters guarda `de` e `ate` na URL (recarregar a página mantém o filtro).
  VEJA TAMBÉM: services/api/mcp.ts, backend/app/Http/Controllers/Api/V1/McpController.php.
-->
<script setup lang="ts">
import { computed } from 'vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BasePaginacao from '@/components/base/BasePaginacao.vue'
import { useApi } from '@/composables/useApi'
import { useFilters } from '@/composables/useFilters'
import { usePagination } from '@/composables/usePagination'
import { listarLacunasMcp } from '@/services/api/mcp'
import type { FiltrosLacunas, LacunaMcp } from '@/types/mcp'
import { formatarDataHora } from '@/utils/formatar'

const { dados, carregando, erro, executar } = useApi(
  listarLacunasMcp,
  'Não foi possível carregar as lacunas.',
)
let ultimosFiltros: FiltrosLacunas = {}

const { filtros, pagina, limpar } = useFilters(
  { de: undefined, ate: undefined } as { de: string | undefined; ate: string | undefined },
  (atuais, paginaAtual) => {
    ultimosFiltros = { ...atuais, page: paginaAtual }
    void executar(ultimosFiltros)
  },
)

const { ultimaPagina, resumo } = usePagination(computed(() => dados.value?.meta))
const temFiltro = computed(() => Boolean(filtros.de || filtros.ate))

const colunas: ColunaTabela<LacunaMcp>[] = [
  { chave: 'criado_em', titulo: 'Quando', formatar: (l) => formatarDataHora(l.criado_em) },
  { chave: 'pergunta', titulo: 'Pergunta' },
  { chave: 'contexto', titulo: 'Contexto', formatar: (l) => l.contexto ?? '—' },
]
</script>

<template>
  <section aria-labelledby="titulo-lacunas" class="flex flex-col gap-3">
    <h2 id="titulo-lacunas" class="text-lg font-semibold text-slate-900">Lacunas</h2>
    <p class="text-sm text-slate-600">
      Perguntas que o modelo não conseguiu responder com as ferramentas do MCP. CPF e CNPJ aparecem
      mascarados.
    </p>

    <form role="search" class="grid gap-3 sm:grid-cols-3" @submit.prevent>
      <BaseInput v-model="filtros.de" label="De" tipo="date" />
      <BaseInput v-model="filtros.ate" label="Até" tipo="date" />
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
      legenda="Lacunas do MCP"
      :carregando="carregando && !dados"
      :erro="erro"
      :mensagem-vazio="
        temFiltro ? 'Nenhuma lacuna nesse período.' : 'Nenhuma lacuna registrada até agora.'
      "
      @tentar-de-novo="executar(ultimosFiltros)"
    />

    <BasePaginacao v-if="dados" v-model="pagina" :ultima-pagina="ultimaPagina" :resumo="resumo" />
  </section>
</template>
