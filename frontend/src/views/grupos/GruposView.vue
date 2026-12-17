<!--
  O QUE É: cadastro de grupos: lista, criar, editar (nome e cor) e excluir.
  POR QUE EXISTE: [Spec 16] o grupo classifica o item e a cor é hexadecimal, escolhida no painel.
  QUEM USA: rota /grupos. Admin edita; os outros papéis só leem.
  CONCEITOS:
    - [Vue] useForm (VeeValidate) no modal, com o PainelCor no v-model da cor.
    - [Vue] BaseModal (Teleport) para criar e editar sem sair da lista.
  VEJA TAMBÉM: components/grupos/PainelCor.vue, docs/specs/16-grupos.md.
-->
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import ModalExclusaoDefinitiva from '@/components/exclusao/ModalExclusaoDefinitiva.vue'
import PainelCor from '@/components/grupos/PainelCor.vue'
import { useApi } from '@/composables/useApi'
import { schemaGrupo } from '@/schemas/grupo'
import { aplicarErros422, mensagemDoErro } from '@/services/api/erros'
import { atualizarGrupo, criarGrupo, excluirGrupo, listarGrupos } from '@/services/api/grupos'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import type { GrupoResumo } from '@/types/item'

const auth = useAuthStore()
const notificacoes = useNotificacoesStore()
const podeEditar = computed(() => auth.temPapel('admin'))

const { dados, carregando, erro, executar } = useApi(
  listarGrupos,
  'Não foi possível carregar os grupos.',
)

onMounted(() => {
  void executar()
})

const colunas = computed<ColunaTabela<GrupoResumo>[]>(() => [
  { chave: 'nome', titulo: 'Nome' },
  { chave: 'cor', titulo: 'Cor' },
  ...(podeEditar.value
    ? [{ chave: 'acoes', titulo: 'Ações', tituloOculto: true, alinhamento: 'direita' as const }]
    : []),
])

const modalAberto = ref(false)
const emEdicao = ref<GrupoResumo | null>(null)
const grupoParaExcluir = ref<GrupoResumo | null>(null)

const { defineField, errors, handleSubmit, isSubmitting, setErrors, resetForm } = useForm({
  validationSchema: toTypedSchema(schemaGrupo),
  initialValues: { nome: '', cor: '#1D4ED8' },
})
const [nome] = defineField('nome')
const [cor] = defineField('cor')

function abrir(grupo: GrupoResumo | null): void {
  emEdicao.value = grupo
  resetForm({
    values: {
      nome: grupo?.nome ?? '',
      cor: grupo?.cor ?? '#1D4ED8',
    },
  })
  modalAberto.value = true
}

const salvar = handleSubmit(async (valores) => {
  const corpo = { nome: valores.nome, cor: valores.cor.toUpperCase() }
  try {
    const salvo = emEdicao.value
      ? await atualizarGrupo(emEdicao.value.id, corpo)
      : await criarGrupo(corpo)
    const lista = dados.value ?? []
    dados.value = emEdicao.value
      ? lista.map((g) => (g.id === salvo.id ? salvo : g))
      : [...lista, salvo].sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'))
    notificacoes.sucesso(emEdicao.value ? 'Grupo atualizado.' : 'Grupo criado.')
    modalAberto.value = false
  } catch (falha) {
    if (!aplicarErros422(setErrors, falha)) {
      notificacoes.erro(mensagemDoErro(falha, 'Não foi possível salvar o grupo.'))
    }
  }
})

async function confirmarExclusao(): Promise<void> {
  const alvo = grupoParaExcluir.value
  if (alvo === null) {
    return
  }
  try {
    await excluirGrupo(alvo.id)
    grupoParaExcluir.value = null
    dados.value = (dados.value ?? []).filter((g) => g.id !== alvo.id)
    notificacoes.sucesso('Grupo excluído.')
  } catch (falha) {
    notificacoes.erro(mensagemDoErro(falha, 'Não foi possível excluir o grupo.'))
  }
}
</script>

<template>
  <section class="flex flex-col gap-4">
    <header class="flex items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-semibold text-slate-900">Grupos</h1>
        <p class="mt-1 text-slate-600">Um item pode ficar num grupo, ou em nenhum.</p>
      </div>
      <BaseButton v-if="podeEditar" @click="abrir(null)">Novo grupo</BaseButton>
    </header>

    <BaseDataTable
      :colunas="colunas"
      :linhas="dados ?? []"
      legenda="Grupos"
      :carregando="carregando && !dados"
      :erro="erro"
      mensagem-vazio="Nenhum grupo cadastrado. O seed cria Educação, Moradia, Alimentação e Assinaturas."
      @tentar-de-novo="executar()"
    >
      <template #cell-cor="{ linha }">
        <span class="inline-flex items-center gap-2">
          <span
            class="inline-block size-3 rounded-full"
            :style="{ backgroundColor: linha.cor }"
            aria-hidden="true"
          />
          <span class="font-mono text-sm text-slate-700">{{ linha.cor }}</span>
        </span>
      </template>
      <template #cell-acoes="{ linha }">
        <div class="flex justify-end gap-3 text-sm">
          <button
            type="button"
            class="text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Editar ${linha.nome}`"
            @click="abrir(linha)"
          >
            Editar
          </button>
          <button
            type="button"
            class="text-red-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
            :aria-label="`Excluir ${linha.nome}`"
            @click="grupoParaExcluir = linha"
          >
            Excluir
          </button>
        </div>
      </template>
    </BaseDataTable>

    <BaseModal v-model:aberto="modalAberto" :titulo="emEdicao ? 'Editar grupo' : 'Novo grupo'">
      <form id="form-grupo" class="flex flex-col gap-4" novalidate @submit="salvar">
        <BaseInput v-model="nome" label="Nome" obrigatorio :erro="errors.nome" />
        <PainelCor v-if="cor" v-model="cor" :nome-grupo="nome || 'grupo'" />
        <p v-if="errors.cor" class="text-sm text-red-700">{{ errors.cor }}</p>
      </form>
      <template #rodape>
        <BaseButton variante="secundario" @click="modalAberto = false">Cancelar</BaseButton>
        <BaseButton tipo="submit" form="form-grupo" :carregando="isSubmitting">Salvar</BaseButton>
      </template>
    </BaseModal>

    <ModalExclusaoDefinitiva
      :aberto="grupoParaExcluir !== null"
      titulo="Excluir grupo"
      :nome="grupoParaExcluir?.nome ?? ''"
      o-que-some="Junto com o grupo saem os itens classificados nele, os lançamentos desses itens e os comprovantes anexados, inclusive os arquivos."
      @update:aberto="grupoParaExcluir = $event ? grupoParaExcluir : null"
      @confirmado="confirmarExclusao"
    />
  </section>
</template>
