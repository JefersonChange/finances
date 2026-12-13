<!--
  O QUE É: tabela de dados genérica, com colunas declaradas, slot por coluna e estados padrão
    (carregando, vazio, erro).
  POR QUE EXISTE: [Spec 13 RN-11] todas as listas (funcionários, tipos, lançamentos) têm o mesmo
    comportamento e acessibilidade; cada tela só diz quais colunas e como desenhar as especiais.
  QUEM USA: FuncionariosView, TiposView, LancamentosView.
  CONCEITOS:
    - [Vue] Componente genérico (generic="T"): `BaseDataTable<Funcionario>` sabe que cada linha é
      um Funcionario; dentro do slot, `linha.nome` é checado pelo TypeScript.
    - [Vue] Scoped slots: `<template #cell-ativo="{ linha }">` desenha a célula "ativo" do jeito da
      tela. A tabela passa a linha para o slot (é o "scoped": o slot recebe dados do filho).
    - [Vue] TransitionGroup: linhas que entram e saem são animadas (ex.: depois de excluir).
    - [Vue] v-memo: a linha só é redesenhada se ela mesma (o objeto) mudar. Em listas grandes, isso
      evita refazer centenas de linhas quando só o estado "carregando" ou outra linha mudou.
    - Chave de cada linha (`:key`): o `id` da linha. Linhas de relatório não têm `id` (são somas por
      funcionário e mês); nelas a tela passa `chaveLinha`, ex.: `(l) => \`${l.mes}-${l.funcionario_id}\``.
  REGRA: componente base não importa store nem service (Spec 13 RN-02).
-->
<script setup lang="ts" generic="T extends object">
import BaseSkeleton from './BaseSkeleton.vue'

export interface ColunaTabela<L> {
  /** Chave do slot `#cell-<chave>`; se for campo de L, é mostrado direto quando não há slot. */
  chave: string
  titulo: string
  alinhamento?: 'esquerda' | 'direita' | 'centro'
  /** Texto da célula quando não há slot (ex.: formatar moeda). */
  formatar?: (linha: L) => string
  /** Esconde o título visualmente (ex.: coluna de ações), mas o leitor de tela lê. */
  tituloOculto?: boolean
}

const props = withDefaults(
  defineProps<{
    colunas: ColunaTabela<T>[]
    linhas: readonly T[]
    /** Legenda da tabela (lida pelo leitor de tela). */
    legenda: string
    carregando?: boolean
    erro?: string | null
    mensagemVazio?: string
    /** Chave única da linha quando ela não tem `id` (ver cabeçalho). */
    chaveLinha?: (linha: T) => number | string
  }>(),
  {
    carregando: false,
    erro: null,
    mensagemVazio: 'Nenhum registro encontrado.',
    chaveLinha: undefined,
  },
)

const emit = defineEmits<{ tentarDeNovo: [] }>()

const classesAlinhamento = {
  esquerda: 'text-left',
  direita: 'text-right',
  centro: 'text-center',
} as const

function chaveDe(linha: T, indice: number): number | string {
  if (props.chaveLinha) return props.chaveLinha(linha)
  const id = (linha as { id?: unknown }).id
  // Sem id nem chaveLinha, a posição serve (a lista não reordena linhas sem identidade).
  return typeof id === 'number' || typeof id === 'string' ? id : indice
}

function valorPadrao(linha: T, coluna: ColunaTabela<T>): string {
  if (coluna.formatar) {
    return coluna.formatar(linha)
  }
  const valor = (linha as Record<string, unknown>)[coluna.chave]
  return valor === null || valor === undefined ? '—' : String(valor)
}
</script>

<template>
  <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="w-full text-sm">
      <caption class="sr-only">
        {{
          props.legenda
        }}
      </caption>
      <thead class="bg-slate-50 text-slate-600">
        <tr>
          <th
            v-for="coluna in props.colunas"
            :key="coluna.chave"
            scope="col"
            class="px-4 py-2 font-medium"
            :class="classesAlinhamento[coluna.alinhamento ?? 'esquerda']"
          >
            <span :class="{ 'sr-only': coluna.tituloOculto }">{{ coluna.titulo }}</span>
          </th>
        </tr>
      </thead>

      <tbody v-if="props.carregando" aria-busy="true">
        <tr v-for="n in 5" :key="n">
          <td v-for="coluna in props.colunas" :key="coluna.chave" class="px-4 py-3">
            <BaseSkeleton />
          </td>
        </tr>
      </tbody>

      <tbody v-else-if="props.erro">
        <tr>
          <td :colspan="props.colunas.length" class="px-4 py-8 text-center">
            <p role="alert" class="text-red-700">{{ props.erro }}</p>
            <button
              type="button"
              class="mt-2 text-blue-700 underline focus-visible:outline-2 focus-visible:outline-blue-600"
              @click="emit('tentarDeNovo')"
            >
              Tentar de novo
            </button>
          </td>
        </tr>
      </tbody>

      <tbody v-else-if="props.linhas.length === 0">
        <tr>
          <td :colspan="props.colunas.length" class="px-4 py-8 text-center text-slate-600">
            <slot name="vazio">{{ props.mensagemVazio }}</slot>
          </td>
        </tr>
      </tbody>

      <!-- [Vue] TransitionGroup com tag="tbody": cada <tr> é um item animado. -->
      <TransitionGroup
        v-else
        tag="tbody"
        enter-active-class="transition-opacity duration-200"
        leave-active-class="transition-opacity duration-200"
        enter-from-class="opacity-0"
        leave-to-class="opacity-0"
      >
        <!-- [Vue] v-memo: redesenha a linha só quando o objeto da linha muda. -->
        <tr
          v-for="(linha, indice) in props.linhas"
          :key="chaveDe(linha, indice)"
          v-memo="[linha, props.colunas]"
          class="border-t border-slate-100 hover:bg-slate-50"
        >
          <td
            v-for="coluna in props.colunas"
            :key="coluna.chave"
            class="px-4 py-2"
            :class="classesAlinhamento[coluna.alinhamento ?? 'esquerda']"
          >
            <!-- [Vue] Scoped slot: a tela decide como desenhar esta célula. -->
            <slot :name="`cell-${coluna.chave}`" :linha="linha">
              {{ valorPadrao(linha, coluna) }}
            </slot>
          </td>
        </tr>
      </TransitionGroup>
    </table>
  </div>
</template>
