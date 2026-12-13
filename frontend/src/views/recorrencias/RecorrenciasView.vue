<!--
  O QUE É: tela de Recorrências com duas abas: "Cadastro" (tabela + modal) e "Aprovar" (rascunhos
    gerados no mês, com seleção, valor editável na linha e aprovação em lote).
  POR QUE EXISTE: [Spec 09 seção 8, RN-08, RN-09]. O comando diário gera os RASCUNHOS; aqui uma
    pessoa confere e aprova. [Invariante I1] o lote é o clique de um humano, e cada item passa por
    AprovarLancamento no backend (um pode falhar sem derrubar os outros).
  QUEM USA: rota /recorrencias (admin e revisor; cadastro só admin).
  CONCEITOS:
    - [Vue] BaseTabs com defineModel: a aba ativa fica na URL (?aba=aprovar), então o link funciona.
    - [Vue] reactive Set de selecionados + computed "todos marcados".
    - Editar o valor na linha salva o rascunho quando o foco sai do campo (PUT /lancamentos/{id}).
  VEJA TAMBÉM: services/api/recorrencias.ts, services/api/lancamentos.ts (aprovarLote).
-->
<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseCheckbox from '@/components/base/BaseCheckbox.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import type { OpcaoSelect } from '@/components/base/BaseSelect.vue'
import BaseTabs from '@/components/base/BaseTabs.vue'
import MoneyInput from '@/components/base/MoneyInput.vue'
import RecorrenciaFormModal from '@/components/recorrencias/RecorrenciaFormModal.vue'
import { useApi } from '@/composables/useApi'
import { extrairErros422, mensagemDoErro } from '@/services/api/erros'
import { listarFuncionarios } from '@/services/api/funcionarios'
import { aprovarLote, atualizarLancamento, listarLancamentos } from '@/services/api/lancamentos'
import { excluirRecorrencia, listarRecorrencias } from '@/services/api/recorrencias'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { useTiposStore } from '@/stores/tipos'
import { ROTULO_DIRECAO, type Lancamento } from '@/types/lancamento'
import type { Recorrencia, ResultadoLote } from '@/types/relatorio'
import { centavosParaDecimal, decimalParaCentavos, type Centavos } from '@/utils/dinheiro'
import { formatarData, formatarMoeda, mesAtual } from '@/utils/formatar'

type Aba = 'cadastro' | 'aprovar'

const auth = useAuthStore()
const tiposStore = useTiposStore()
const notificacoes = useNotificacoesStore()
const route = useRoute()
const router = useRouter()
const ehAdmin = computed(() => auth.temPapel('admin'))

// ---- Abas (na URL) ----
const abas: { chave: Aba; rotulo: string }[] = [
  { chave: 'cadastro', rotulo: 'Cadastro' },
  { chave: 'aprovar', rotulo: 'Aprovar' },
]
const aba = ref<Aba>(route.query.aba === 'aprovar' ? 'aprovar' : 'cadastro')
watch(aba, (nova) => void router.replace({ query: { ...route.query, aba: nova } }))

// ---- Cadastro ----
const cadastro = useApi(listarRecorrencias, 'Não foi possível carregar as recorrências.')
const opcoesFuncionario = ref<OpcaoSelect<number>[]>([])
const opcoesTipo = computed<OpcaoSelect<number>[]>(() =>
  tiposStore.tipos
    .filter((t) => t.ativo)
    .map((t) => ({ valor: t.id, rotulo: t.nome, grupo: ROTULO_DIRECAO[t.direcao] })),
)

onMounted(async () => {
  void cadastro.executar()
  void tiposStore.carregar().catch(() => undefined)
  if (ehAdmin.value) {
    const lista = await listarFuncionarios({ ativo: '1', per_page: 100 }).catch(() => null)
    opcoesFuncionario.value = (lista?.data ?? []).map((f) => ({ valor: f.id, rotulo: f.nome }))
  }
})

const colunasCadastro = computed<ColunaTabela<Recorrencia>[]>(() => [
  { chave: 'funcionario', titulo: 'Funcionário', formatar: (r) => r.funcionario.nome },
  { chave: 'descricao', titulo: 'Descrição' },
  {
    chave: 'valor',
    titulo: 'Valor',
    alinhamento: 'direita',
    formatar: (r) => formatarMoeda(r.valor),
  },
  { chave: 'dia_do_mes', titulo: 'Dia', alinhamento: 'direita' },
  {
    chave: 'vigencia',
    titulo: 'Vigência',
    formatar: (r) => `${formatarData(r.inicio)} a ${r.fim ? formatarData(r.fim) : 'sem fim'}`,
  },
  { chave: 'ativo', titulo: 'Situação', formatar: (r) => (r.ativo ? 'Ativa' : 'Inativa') },
  ...(ehAdmin.value
    ? [{ chave: 'acoes', titulo: 'Ações', tituloOculto: true, alinhamento: 'direita' as const }]
    : []),
])

const modalAberto = ref(false)
const emEdicao = ref<Recorrencia | null>(null)
function abrirModal(r: Recorrencia | null): void {
  emEdicao.value = r
  modalAberto.value = true
}
function aoSalvar(): void {
  notificacoes.sucesso('Recorrência salva.')
  void cadastro.executar()
}
async function excluir(r: Recorrencia): Promise<void> {
  if (!window.confirm(`Excluir a recorrência "${r.descricao}" de ${r.funcionario.nome}?`)) return
  try {
    await excluirRecorrencia(r.id)
    notificacoes.sucesso('Recorrência excluída.')
    void cadastro.executar()
  } catch (e) {
    // 409: já gerou lançamentos → desative em vez de excluir.
    notificacoes.erro(mensagemDoErro(e, 'Não foi possível excluir.'))
  }
}

// ---- Aprovar ----
const competencia = ref(mesAtual())
const rascunhos = useApi(listarLancamentos, 'Não foi possível carregar os rascunhos.')
function carregarRascunhos(): void {
  if (!/^\d{4}-\d{2}$/.test(competencia.value)) return
  const [ano, mes] = competencia.value.split('-').map(Number)
  const ultimoDia = new Date(Date.UTC(ano ?? 1970, mes ?? 1, 0)).getUTCDate()
  selecionados.clear()
  valoresEditados.clear()
  resultado.value = null
  void rascunhos.executar({
    origem: 'RECORRENTE',
    status: 'RASCUNHO',
    de: `${competencia.value}-01`,
    ate: `${competencia.value}-${String(ultimoDia).padStart(2, '0')}`,
    per_page: 100,
  })
}

const linhas = computed(() => rascunhos.dados.value?.data ?? [])
// [Vue] reactive(Set): `selecionados.has(id)` é reativo no template.
const selecionados = reactive(new Set<number>())
const todosMarcados = computed({
  get: () => linhas.value.length > 0 && linhas.value.every((l) => selecionados.has(l.id)),
  set: (marcar: boolean) => {
    selecionados.clear()
    if (marcar) linhas.value.forEach((l) => selecionados.add(l.id))
  },
})
function alternar(id: number, marcar: boolean): void {
  if (marcar) selecionados.add(id)
  else selecionados.delete(id)
}

const salvandoValor = ref<number | null>(null)
// Valor digitado em cada linha. Só é salvo quando o foco sai do campo (não a cada tecla).
const valoresEditados = reactive(new Map<number, Centavos | null>())
function valorDaLinha(l: Lancamento): Centavos | null {
  return valoresEditados.has(l.id)
    ? (valoresEditados.get(l.id) ?? null)
    : decimalParaCentavos(l.valor)
}
/** [Spec 09 RN-09] Salva o novo valor do rascunho (ex.: salário com hora extra). */
async function salvarValor(l: Lancamento, novo: Centavos | null): Promise<void> {
  if (novo === null || novo <= 0 || novo === decimalParaCentavos(l.valor)) return
  salvandoValor.value = l.id
  try {
    await atualizarLancamento(l.id, {
      tipo_id: l.tipo.id,
      descricao: l.descricao,
      valor: centavosParaDecimal(novo),
      data_competencia: l.data_competencia,
      data_pagamento: l.data_pagamento,
      observacao: l.observacao,
      rateios: l.rateios.map((r) => ({
        funcionario_id: r.funcionario_id,
        percentual: r.percentual,
      })),
    })
    notificacoes.sucesso('Valor do rascunho atualizado.')
    valoresEditados.delete(l.id)
    carregarRascunhos()
  } catch (e) {
    const campos = extrairErros422(e)
    notificacoes.erro(
      campos
        ? Object.values(campos).join(' ')
        : mensagemDoErro(e, 'Não foi possível salvar o valor.'),
    )
  } finally {
    salvandoValor.value = null
  }
}

const colunasAprovar: ColunaTabela<Lancamento>[] = [
  { chave: 'selecao', titulo: 'Selecionar', tituloOculto: true },
  {
    chave: 'data_competencia',
    titulo: 'Competência',
    formatar: (l) => formatarData(l.data_competencia),
  },
  {
    chave: 'funcionario',
    titulo: 'Funcionário',
    formatar: (l) => l.rateios[0]?.funcionario_nome ?? '—',
  },
  { chave: 'descricao', titulo: 'Descrição' },
  { chave: 'valor', titulo: 'Valor', alinhamento: 'direita' },
]

const aprovando = ref(false)
const resultado = ref<ResultadoLote | null>(null)
async function aprovarSelecionados(): Promise<void> {
  const ids = [...selecionados]
  if (ids.length === 0) return
  if (
    !window.confirm(`Aprovar ${ids.length} rascunho(s)? Você ficará registrado como quem aprovou.`)
  )
    return
  aprovando.value = true
  try {
    resultado.value = await aprovarLote(ids)
    const { aprovados, falhas } = resultado.value
    if (aprovados.length) notificacoes.sucesso(`${aprovados.length} rascunho(s) aprovado(s).`)
    if (falhas.length)
      notificacoes.erro(`${falhas.length} não puderam ser aprovado(s). Veja a lista.`)
    const guardado = resultado.value
    carregarRascunhos()
    resultado.value = guardado
  } catch (e) {
    notificacoes.erro(mensagemDoErro(e, 'Não foi possível aprovar.'))
  } finally {
    aprovando.value = false
  }
}

// Por último: o `immediate` chama carregarRascunhos(), que usa as variáveis declaradas acima.
watch(aba, (a) => a === 'aprovar' && carregarRascunhos(), { immediate: true })
watch(competencia, carregarRascunhos)
</script>

<template>
  <section class="flex flex-col gap-4">
    <h1 class="text-2xl font-semibold text-slate-900">Recorrências</h1>

    <BaseTabs v-model="aba" :abas="abas" rotulo="Seções de recorrências">
      <template #cadastro>
        <div class="flex flex-col gap-3">
          <div v-if="ehAdmin" class="flex justify-end">
            <BaseButton @click="abrirModal(null)">Nova recorrência</BaseButton>
          </div>
          <BaseDataTable
            :colunas="colunasCadastro"
            :linhas="cadastro.dados.value ?? []"
            legenda="Recorrências cadastradas"
            :carregando="cadastro.carregando.value && !cadastro.dados.value"
            :erro="cadastro.erro.value"
            mensagem-vazio="Nenhuma recorrência."
            @tentar-de-novo="cadastro.executar()"
          >
            <template #cell-acoes="{ linha }">
              <div class="flex justify-end gap-3 text-sm">
                <button
                  type="button"
                  class="text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
                  :aria-label="`Editar recorrência ${linha.descricao}`"
                  @click="abrirModal(linha)"
                >
                  Editar
                </button>
                <button
                  type="button"
                  class="text-red-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
                  :aria-label="`Excluir recorrência ${linha.descricao}`"
                  @click="excluir(linha)"
                >
                  Excluir
                </button>
              </div>
            </template>
          </BaseDataTable>
        </div>
      </template>

      <template #aprovar>
        <div class="flex flex-col gap-3">
          <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="w-48">
              <BaseInput v-model="competencia" label="Competência" tipo="month" />
            </div>
            <div class="flex items-center gap-4">
              <BaseCheckbox v-model="todosMarcados" label="Marcar todos" />
              <BaseButton
                :carregando="aprovando"
                :desabilitado="selecionados.size === 0"
                @click="aprovarSelecionados"
              >
                Aprovar selecionados ({{ selecionados.size }})
              </BaseButton>
            </div>
          </div>

          <BaseDataTable
            :colunas="colunasAprovar"
            :linhas="linhas"
            legenda="Rascunhos gerados por recorrências"
            :carregando="rascunhos.carregando.value && !rascunhos.dados.value"
            :erro="rascunhos.erro.value"
            mensagem-vazio="Nenhum rascunho para aprovar neste mês."
            @tentar-de-novo="carregarRascunhos"
          >
            <template #cell-selecao="{ linha }">
              <input
                type="checkbox"
                class="size-4 focus-visible:outline-2 focus-visible:outline-blue-600"
                :checked="selecionados.has(linha.id)"
                :aria-label="`Selecionar ${linha.descricao} de ${formatarData(linha.data_competencia)}`"
                @change="alternar(linha.id, ($event.target as HTMLInputElement).checked)"
              />
            </template>
            <template #cell-valor="{ linha }">
              <div
                class="ml-auto w-40"
                :aria-busy="salvandoValor === linha.id"
                @focusout="salvarValor(linha, valorDaLinha(linha))"
              >
                <MoneyInput
                  :model-value="valorDaLinha(linha)"
                  :label="`Valor de ${linha.descricao}`"
                  @update:model-value="(v: Centavos | null) => valoresEditados.set(linha.id, v)"
                />
              </div>
            </template>
          </BaseDataTable>

          <div
            v-if="resultado && resultado.falhas.length"
            role="alert"
            class="rounded-md border border-red-200 bg-red-50 p-3 text-sm"
          >
            <p class="font-medium text-red-800">Não aprovados:</p>
            <ul class="mt-1 list-disc pl-5">
              <li v-for="f in resultado.falhas" :key="f.id">#{{ f.id }}: {{ f.motivo }}</li>
            </ul>
          </div>
        </div>
      </template>
    </BaseTabs>

    <RecorrenciaFormModal
      v-model:aberto="modalAberto"
      :recorrencia="emEdicao"
      :opcoes-funcionario="opcoesFuncionario"
      :opcoes-tipo="opcoesTipo"
      @salvo="aoSalvar"
    />
  </section>
</template>
