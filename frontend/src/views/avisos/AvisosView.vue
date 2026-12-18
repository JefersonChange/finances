<!--
  O QUE É: lista de custos e retornos que não têm nenhum comprovante.
  POR QUE EXISTE: [Spec 04 RN-20] o arquivo não é obrigatório no cadastro. Quem salvou sem
    anexo precisa ver o aviso, sem impedir aprovar nem fechar o mês.
  QUEM USA: rota /avisos (todos os papéis que entram no sistema).
  CONCEITOS:
    - [Vue] useApi + useFilters + usePagination, o mesmo desenho das outras listas.
    - A exclamação é o sinal visual; a frase ao lado é o que o leitor de tela lê.
  VEJA TAMBÉM: docs/specs/04-lancamentos.md, services/api/lancamentos.ts.
-->
<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BasePaginacao from '@/components/base/BasePaginacao.vue'
import { useApi } from '@/composables/useApi'
import { useFilters } from '@/composables/useFilters'
import { usePagination } from '@/composables/usePagination'
import { listarLancamentos } from '@/services/api/lancamentos'
import { useAuthStore } from '@/stores/auth'
import { ROTULO_DIRECAO, type Direcao, type Lancamento } from '@/types/lancamento'
import { rotaEditar, rotaLista } from '@/utils/rotasItemLancamento'
import { formatarData, formatarMoeda } from '@/utils/formatar'

const auth = useAuthStore()
const opera = computed(() => auth.temPapel('admin', 'revisor'))

const { dados, carregando, erro, executar } = useApi(
  listarLancamentos,
  'Não foi possível carregar os avisos.',
)

const { pagina } = useFilters({}, (_filtros, paginaAtual) => {
  void executar({ sem_comprovante: true, page: paginaAtual })
})
const recarregar = () => executar({ sem_comprovante: true, page: pagina.value })
const { ultimaPagina, resumo } = usePagination(computed(() => dados.value?.meta))

const colunas: ColunaTabela<Lancamento>[] = [
  { chave: 'aviso', titulo: 'Aviso' },
  { chave: 'item', titulo: 'Item', formatar: (l) => l.item?.nome ?? '—' },
  {
    chave: 'direcao',
    titulo: 'Direção',
    formatar: (l) => (l.direcao ? ROTULO_DIRECAO[l.direcao] : '—'),
  },
  { chave: 'descricao', titulo: 'Descrição' },
  {
    chave: 'data_competencia',
    titulo: 'Competência',
    formatar: (l) => formatarData(l.data_competencia),
  },
  {
    chave: 'valor',
    titulo: 'Valor',
    alinhamento: 'direita',
    formatar: (l) => formatarMoeda(l.valor),
  },
  { chave: 'acoes', titulo: 'Ações', tituloOculto: true, alinhamento: 'direita' },
]

function direcaoDe(l: Lancamento): Direcao | null {
  return l.direcao === 'CUSTO' || l.direcao === 'RETORNO' ? l.direcao : null
}

/** Quem lança abre o formulário, onde o anexo entra mesmo depois de aprovado. Consulta só vê a lista. */
function destino(l: Lancamento) {
  const direcao = direcaoDe(l)
  if (direcao === null) return { name: 'itens' }
  if (opera.value) return rotaEditar(l.item_id, direcao, l.id)
  return rotaLista(l.item_id, direcao)
}

function rotuloAcao(l: Lancamento): string {
  const direcao = direcaoDe(l)
  if (opera.value && direcao !== null) return 'Anexar comprovante'
  return 'Ver na lista'
}
</script>

<template>
  <div class="space-y-4">
    <header>
      <h1 class="text-2xl font-semibold text-slate-900">Avisos</h1>
      <p class="mt-1 text-sm text-slate-600">
        Lançamentos de custo e de retorno salvos sem comprovante. O aviso não impede aprovar nem
        fechar o mês.
      </p>
    </header>

    <BaseDataTable
      :colunas="colunas"
      :linhas="dados?.data ?? []"
      :carregando="carregando && !dados"
      :erro="erro"
      mensagem-vazio="Nenhum lançamento sem comprovante."
      legenda="Lançamentos sem comprovante"
      @tentar-de-novo="recarregar"
    >
      <template #cell-aviso>
        <p class="flex items-center gap-2 text-sm text-amber-900">
          <span
            class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-amber-100 text-base font-bold text-amber-800"
            aria-hidden="true"
            >!</span
          >
          Este lançamento não tem comprovante.
        </p>
      </template>
      <template #cell-acoes="{ linha }">
        <RouterLink
          :to="destino(linha)"
          class="text-sm text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
          :aria-label="`${rotuloAcao(linha)}: ${linha.descricao}`"
        >
          {{ rotuloAcao(linha) }}
        </RouterLink>
      </template>
    </BaseDataTable>

    <BasePaginacao v-if="dados" v-model="pagina" :ultima-pagina="ultimaPagina" :resumo="resumo" />
  </div>
</template>
