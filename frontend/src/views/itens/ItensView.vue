<!--
  O QUE É: lista de itens com filtros (nome, ativo) e paginação.
  POR QUE EXISTE: [Spec 02 seção 8] ponto de partida para ver, criar e editar itens (cartão de
    crédito, curso, carro...) e para lançar custos e retornos de cada um.
  QUEM USA: rota /itens. Fica dentro do KeepAlive do AppLayout: ao voltar do detalhe, os
    filtros e a página continuam como estavam.
  CONCEITOS:
    - [Vue] Composables: useFilters (filtros na URL), useApi (estados), usePagination.
    - [Vue] Scoped slot do BaseDataTable para as colunas "Ativo" e "Ações".
    - Sem permissão: o botão "Novo" só aparece para admin; o backend recusa (403) de qualquer jeito.
    - Custos e Retornos abrem as listas do item (editar, aprovar, rejeitar, desaprovar). Adicionar
      abre o formulário e só aparece para admin e revisor.
  VEJA TAMBÉM: docs/specs/02-itens.md, ItemLancamentosView.vue, services/api/itens.ts.
-->
<script setup lang="ts">
import { computed, ref } from 'vue'
import BaseBadge from '@/components/base/BaseBadge.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BasePaginacao from '@/components/base/BasePaginacao.vue'
import BaseSelect from '@/components/base/BaseSelect.vue'
import ModalExclusaoDefinitiva from '@/components/exclusao/ModalExclusaoDefinitiva.vue'
import { useApi } from '@/composables/useApi'
import { useFilters } from '@/composables/useFilters'
import { usePagination } from '@/composables/usePagination'
import { mensagemDoErro } from '@/services/api/erros'
import { excluirItem, listarItens } from '@/services/api/itens'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import type { FiltrosItens, Item } from '@/types/item'
import { rotaLista, rotaNovo, rotuloAdicionar, rotuloLista } from '@/utils/rotasItemLancamento'

const auth = useAuthStore()
const notificacoes = useNotificacoesStore()
const podeEditar = computed(() => auth.temPapel('admin'))
const podeLancar = computed(() => auth.temPapel('admin', 'revisor'))
const itemParaExcluir = ref<Item | null>(null)

const { dados, carregando, erro, executar } = useApi(
  listarItens,
  'Não foi possível carregar os itens.',
)
let ultimosFiltros: FiltrosItens = {}

const { filtros, pagina, limpar } = useFilters(
  { nome: undefined, ativo: undefined } as {
    nome: string | undefined
    ativo: '1' | '0' | undefined
  },
  (atuais, paginaAtual) => {
    ultimosFiltros = { ...atuais, page: paginaAtual }
    void executar(ultimosFiltros)
  },
)

const { ultimaPagina, resumo } = usePagination(computed(() => dados.value?.meta))
const temFiltro = computed(() => Boolean(filtros.nome || filtros.ativo))

const colunas: ColunaTabela<Item>[] = [
  { chave: 'nome', titulo: 'Nome' },
  { chave: 'descricao', titulo: 'Descrição', formatar: (i) => i.descricao ?? '—' },
  { chave: 'grupo', titulo: 'Grupo', formatar: (i) => i.grupo?.nome ?? '—' },
  { chave: 'ativo', titulo: 'Situação' },
  { chave: 'acoes', titulo: 'Ações', tituloOculto: true, alinhamento: 'direita' },
]

async function confirmarExclusao(): Promise<void> {
  const alvo = itemParaExcluir.value
  if (alvo === null) {
    return
  }
  try {
    await excluirItem(alvo.id)
    itemParaExcluir.value = null
    notificacoes.sucesso('Item excluído.')
    void executar(ultimosFiltros)
  } catch (falha) {
    notificacoes.erro(mensagemDoErro(falha, 'Não foi possível excluir o item.'))
  }
}
</script>

<template>
  <section class="flex flex-col gap-4">
    <header class="flex items-center justify-between">
      <h1 class="text-2xl font-semibold text-slate-900">Itens</h1>
      <RouterLink
        v-if="podeEditar"
        :to="{ name: 'item-novo' }"
        class="rounded-md bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      >
        Novo item
      </RouterLink>
    </header>

    <form role="search" class="grid gap-3 sm:grid-cols-3" @submit.prevent>
      <BaseInput v-model.trim="filtros.nome" label="Nome" tipo="search" />
      <BaseSelect
        v-model="filtros.ativo"
        label="Situação"
        vazio="Todos"
        :opcoes="[
          { valor: '1', rotulo: 'Ativos' },
          { valor: '0', rotulo: 'Inativos' },
        ]"
      />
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
      legenda="Lista de itens"
      :carregando="carregando && !dados"
      :erro="erro"
      @tentar-de-novo="executar(ultimosFiltros)"
    >
      <template #vazio>
        <span v-if="temFiltro">Nenhum resultado para esses filtros.</span>
        <span v-else>
          Nenhum item cadastrado. Ex.: cartão de crédito, curso, carro.
          <RouterLink
            v-if="podeEditar"
            :to="{ name: 'item-novo' }"
            class="text-blue-700 underline"
          >
            Cadastrar o primeiro
          </RouterLink>
        </span>
      </template>
      <template #cell-nome="{ linha }">
        <RouterLink
          :to="{ name: 'item-detalhe', params: { id: linha.id } }"
          class="font-medium text-blue-800 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          {{ linha.nome }}
        </RouterLink>
      </template>
      <template #cell-grupo="{ linha }">
        <span v-if="linha.grupo" class="inline-flex items-center gap-2">
          <span
            class="inline-block size-3 rounded-full"
            :style="{ backgroundColor: linha.grupo.cor }"
            aria-hidden="true"
          />
          {{ linha.grupo.nome }}
        </span>
        <span v-else>—</span>
      </template>
      <template #cell-ativo="{ linha }">
        <BaseBadge :cor="linha.ativo ? 'verde' : 'cinza'">{{
          linha.ativo ? 'Ativo' : 'Inativo'
        }}</BaseBadge>
      </template>
      <template #cell-acoes="{ linha }">
        <div class="flex flex-wrap justify-end gap-2">
          <RouterLink
            :to="rotaLista(linha.id, 'CUSTO')"
            class="text-sm text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Ver ${rotuloLista('CUSTO').toLowerCase()} de ${linha.nome}`"
          >
            {{ rotuloLista('CUSTO') }}
          </RouterLink>
          <RouterLink
            :to="rotaLista(linha.id, 'RETORNO')"
            class="text-sm text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Ver ${rotuloLista('RETORNO').toLowerCase()} de ${linha.nome}`"
          >
            {{ rotuloLista('RETORNO') }}
          </RouterLink>
          <RouterLink
            v-if="podeLancar"
            :to="rotaNovo(linha.id, 'CUSTO')"
            class="text-sm text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`${rotuloAdicionar('CUSTO')} de ${linha.nome}`"
          >
            {{ rotuloAdicionar('CUSTO') }}
          </RouterLink>
          <RouterLink
            v-if="podeLancar"
            :to="rotaNovo(linha.id, 'RETORNO')"
            class="text-sm text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`${rotuloAdicionar('RETORNO')} de ${linha.nome}`"
          >
            {{ rotuloAdicionar('RETORNO') }}
          </RouterLink>
          <RouterLink
            v-if="podeEditar"
            :to="{ name: 'item-editar', params: { id: linha.id } }"
            class="text-sm text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Editar ${linha.nome}`"
          >
            Editar
          </RouterLink>
          <button
            v-if="podeEditar"
            type="button"
            class="text-sm text-red-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Excluir ${linha.nome}`"
            @click="itemParaExcluir = linha"
          >
            Excluir
          </button>
        </div>
      </template>
    </BaseDataTable>

    <ModalExclusaoDefinitiva
      :aberto="itemParaExcluir !== null"
      titulo="Excluir item"
      :nome="itemParaExcluir?.nome ?? ''"
      o-que-some="Junto com o item saem os lançamentos (custos e retornos) e os comprovantes anexados, inclusive os arquivos."
      @update:aberto="itemParaExcluir = $event ? itemParaExcluir : null"
      @confirmado="confirmarExclusao"
    />

    <BasePaginacao v-if="dados" v-model="pagina" :ultima-pagina="ultimaPagina" :resumo="resumo" />
  </section>
</template>
