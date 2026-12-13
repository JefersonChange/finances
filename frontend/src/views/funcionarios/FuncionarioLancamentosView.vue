<!--
  O QUE É: lista de custos ou retornos de um funcionário (rateio em que ele participa).
  POR QUE EXISTE: [Spec 02/04 seção 8] substitui o menu global de Lançamentos; cada direção é
    uma tela com filtro fixo de tipo e link para o formulário no mesmo contexto.
  QUEM USA: rotas /funcionarios/:funcionarioId/custos e /funcionarios/:funcionarioId/retornos.
  VEJA TAMBÉM: LancamentoFormView.vue, utils/rotasFuncionarioLancamento.ts.
-->
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import BaseBadge from '@/components/base/BaseBadge.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BasePaginacao from '@/components/base/BasePaginacao.vue'
import BaseSelect, { type OpcaoSelect } from '@/components/base/BaseSelect.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import ModalAjuste from '@/components/lancamentos/ModalAjuste.vue'
import ModalMotivo from '@/components/lancamentos/ModalMotivo.vue'
import StatusLancamentoBadge from '@/components/lancamentos/StatusLancamentoBadge.vue'
import { useApi } from '@/composables/useApi'
import { useFilters } from '@/composables/useFilters'
import { usePagination } from '@/composables/usePagination'
import { extrairErros422, mensagemDoErro } from '@/services/api/erros'
import { buscarFuncionario } from '@/services/api/funcionarios'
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
import type { DadosAjusteApi } from '@/schemas/ajuste'
import {
  ROTULO_ORIGEM,
  ROTULO_STATUS,
  type Direcao,
  type FiltrosLancamentos,
  type Lancamento,
  type OrigemLancamento,
  type StatusLancamento,
} from '@/types/lancamento'
import {
  rotaEditar,
  rotaLista,
  rotaNovo,
  rotuloLista,
  rotuloNovo,
  rotuloTipo,
} from '@/utils/rotasFuncionarioLancamento'
import { formatarData, formatarMoeda } from '@/utils/formatar'

const props = defineProps<{ funcionarioId: string }>()
const rota = useRoute()
const direcao = computed(() => {
  const d = rota.meta.direcao
  if (d === 'CUSTO' || d === 'RETORNO') return d
  return 'CUSTO' as Direcao
})

const idFuncionario = computed(() => Number(props.funcionarioId))

const auth = useAuthStore()
const tiposStore = useTiposStore()
const notificacoes = useNotificacoesStore()

const operaLancamentos = computed(() => auth.temPapel('admin', 'revisor'))
const ehAdmin = computed(() => auth.temPapel('admin'))

const nomeFuncionario = ref('')
const carregandoCabecalho = ref(true)

const { dados, carregando, erro, executar } = useApi(
  listarLancamentos,
  'Não foi possível carregar os lançamentos.',
)
let ultimosFiltros: FiltrosLancamentos = {}

const { filtros, pagina, limpar } = useFilters(
  {
    q: undefined,
    tipo_id: undefined,
    status: undefined,
    origem: undefined,
    de: undefined,
    ate: undefined,
  } as {
    q: string | undefined
    tipo_id: number | undefined
    status: StatusLancamento | undefined
    origem: OrigemLancamento | undefined
    de: string | undefined
    ate: string | undefined
  },
  (atuais, paginaAtual) => {
    ultimosFiltros = {
      ...atuais,
      funcionario_id: idFuncionario.value,
      direcao: direcao.value,
      page: paginaAtual,
    }
    void executar(ultimosFiltros)
  },
  { numeros: ['tipo_id'] },
)
const recarregar = () => executar(ultimosFiltros)

onMounted(async () => {
  void tiposStore.carregar().catch(() => undefined)
  try {
    const f = await buscarFuncionario(idFuncionario.value)
    nomeFuncionario.value = f.nome
  } catch {
    nomeFuncionario.value = `Funcionário #${props.funcionarioId}`
  } finally {
    carregandoCabecalho.value = false
  }
})

const { ultimaPagina, resumo } = usePagination(computed(() => dados.value?.meta))

function ligarFiltro<K extends keyof typeof filtros>(chave: K) {
  return computed({
    get: () => filtros[chave] ?? null,
    set: (v) => {
      ;(filtros as Record<string, unknown>)[chave] = v ?? undefined
    },
  })
}
const filtroTipo = ligarFiltro('tipo_id')
const filtroStatus = ligarFiltro('status')
const filtroOrigem = ligarFiltro('origem')

const opcoesTipo = computed<OpcaoSelect<number>[]>(() =>
  tiposStore.tipos
    .filter((t) => t.direcao === direcao.value)
    .map((t) => ({ valor: t.id, rotulo: t.nome })),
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
    <nav class="text-sm text-slate-600">
      <RouterLink :to="{ name: 'funcionarios' }" class="text-blue-700 underline">Funcionários</RouterLink>
      <span aria-hidden="true"> › </span>
      <RouterLink
        :to="{ name: 'funcionario-detalhe', params: { id: funcionarioId } }"
        class="text-blue-700 underline"
      >
        <template v-if="carregandoCabecalho">
          <BaseSkeleton largura="8rem" altura="1rem" />
        </template>
        <template v-else>{{ nomeFuncionario }}</template>
      </RouterLink>
    </nav>

    <header class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-semibold text-slate-900">
          {{ rotuloLista(direcao) }} · {{ nomeFuncionario }}
        </h1>
        <RouterLink
          :to="rotaLista(idFuncionario, direcao === 'CUSTO' ? 'RETORNO' : 'CUSTO')"
          class="text-sm text-blue-700 underline"
        >
          Ver {{ direcao === 'CUSTO' ? 'retornos' : 'custos' }}
        </RouterLink>
      </div>
      <RouterLink
        v-if="operaLancamentos"
        :to="rotaNovo(idFuncionario, direcao)"
        class="rounded-md bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      >
        {{ rotuloNovo(direcao) }}
      </RouterLink>
    </header>

    <form role="search" class="grid gap-3 sm:grid-cols-4" @submit.prevent>
      <BaseInput v-model.trim="filtros.q" label="Buscar na descrição" tipo="search" />
      <BaseSelect v-model="filtroTipo" :label="rotuloTipo(direcao)" vazio="Todos" :opcoes="opcoesTipo" />
      <BaseSelect v-model="filtroStatus" label="Status" vazio="Todos" :opcoes="opcoes(ROTULO_STATUS)" />
      <BaseSelect v-model="filtroOrigem" label="Origem" vazio="Todas" :opcoes="opcoes(ROTULO_ORIGEM)" />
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
      :legenda="`Lançamentos de ${rotuloLista(direcao).toLowerCase()} do funcionário`"
      :carregando="carregando && !dados"
      :erro="erro"
      :mensagem-vazio="
        temFiltro
          ? 'Nenhum lançamento para esses filtros.'
          : `Nenhum ${direcao === 'CUSTO' ? 'custo' : 'retorno'} cadastrado para este funcionário.`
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
              :to="rotaEditar(idFuncionario, direcao, linha.id)"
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