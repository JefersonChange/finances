<!--
  O QUE É: lista de funcionários com filtros (nome, cargo, ativo) e paginação.
  POR QUE EXISTE: [Spec 02 seção 8] ponto de partida para ver, criar e editar funcionários.
  QUEM USA: rota /funcionarios. Fica dentro do KeepAlive do AppLayout: ao voltar do detalhe, os
    filtros e a página continuam como estavam.
  CONCEITOS:
    - [Vue] Composables: useFilters (filtros na URL), useApi (estados), usePagination.
    - [Vue] Scoped slot do BaseDataTable para as colunas "Ativo" e "Ações".
    - Sem permissão: o botão "Novo" só aparece para admin; o backend recusa (403) de qualquer jeito.
  VEJA TAMBÉM: docs/specs/02-funcionarios.md, services/api/funcionarios.ts.
-->
<script setup lang="ts">
import { computed } from 'vue'
import BaseBadge from '@/components/base/BaseBadge.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BasePaginacao from '@/components/base/BasePaginacao.vue'
import BaseSelect from '@/components/base/BaseSelect.vue'
import { useApi } from '@/composables/useApi'
import { useFilters } from '@/composables/useFilters'
import { usePagination } from '@/composables/usePagination'
import { listarFuncionarios } from '@/services/api/funcionarios'
import { useAuthStore } from '@/stores/auth'
import type { FiltrosFuncionarios, Funcionario } from '@/types/funcionario'
import { formatarData } from '@/utils/formatar'
import { rotaNovo, rotuloAdicionar } from '@/utils/rotasFuncionarioLancamento'

const auth = useAuthStore()
const podeEditar = computed(() => auth.temPapel('admin'))
const podeLancar = computed(() => auth.temPapel('admin', 'revisor'))

const { dados, carregando, erro, executar } = useApi(
  listarFuncionarios,
  'Não foi possível carregar os funcionários.',
)
let ultimosFiltros: FiltrosFuncionarios = {}

const { filtros, pagina, limpar } = useFilters(
  { nome: undefined, cargo: undefined, ativo: undefined } as {
    nome: string | undefined
    cargo: string | undefined
    ativo: '1' | '0' | undefined
  },
  (atuais, paginaAtual) => {
    ultimosFiltros = { ...atuais, page: paginaAtual }
    void executar(ultimosFiltros)
  },
)

const { ultimaPagina, resumo } = usePagination(computed(() => dados.value?.meta))
const temFiltro = computed(() => Boolean(filtros.nome || filtros.cargo || filtros.ativo))

const colunas: ColunaTabela<Funcionario>[] = [
  { chave: 'nome', titulo: 'Nome' },
  { chave: 'cargo', titulo: 'Cargo' },
  { chave: 'cpf', titulo: 'CPF' },
  { chave: 'admitido_em', titulo: 'Admissão', formatar: (f) => formatarData(f.admitido_em) },
  { chave: 'ativo', titulo: 'Situação' },
  { chave: 'acoes', titulo: 'Ações', tituloOculto: true, alinhamento: 'direita' },
]
</script>

<template>
  <section class="flex flex-col gap-4">
    <header class="flex items-center justify-between">
      <h1 class="text-2xl font-semibold text-slate-900">Funcionários</h1>
      <RouterLink
        v-if="podeEditar"
        :to="{ name: 'funcionario-novo' }"
        class="rounded-md bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      >
        Novo funcionário
      </RouterLink>
    </header>

    <form role="search" class="grid gap-3 sm:grid-cols-4" @submit.prevent>
      <BaseInput v-model.trim="filtros.nome" label="Nome" tipo="search" />
      <BaseInput v-model.trim="filtros.cargo" label="Cargo" tipo="search" />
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
      legenda="Lista de funcionários"
      :carregando="carregando && !dados"
      :erro="erro"
      @tentar-de-novo="executar(ultimosFiltros)"
    >
      <template #vazio>
        <span v-if="temFiltro">Nenhum resultado para esses filtros.</span>
        <span v-else>
          Nenhum funcionário cadastrado.
          <RouterLink
            v-if="podeEditar"
            :to="{ name: 'funcionario-novo' }"
            class="text-blue-700 underline"
          >
            Cadastrar o primeiro
          </RouterLink>
        </span>
      </template>
      <template #cell-nome="{ linha }">
        <RouterLink
          :to="{ name: 'funcionario-detalhe', params: { id: linha.id } }"
          class="font-medium text-blue-800 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          {{ linha.nome }}
        </RouterLink>
      </template>
      <template #cell-ativo="{ linha }">
        <BaseBadge :cor="linha.ativo ? 'verde' : 'cinza'">{{
          linha.ativo ? 'Ativo' : 'Inativo'
        }}</BaseBadge>
      </template>
      <template #cell-acoes="{ linha }">
        <div class="flex flex-wrap justify-end gap-2">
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
            :to="{ name: 'funcionario-editar', params: { id: linha.id } }"
            class="text-sm text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Editar ${linha.nome}`"
          >
            Editar
          </RouterLink>
        </div>
      </template>
    </BaseDataTable>

    <BasePaginacao v-if="dados" v-model="pagina" :ultima-pagina="ultimaPagina" :resumo="resumo" />
  </section>
</template>
