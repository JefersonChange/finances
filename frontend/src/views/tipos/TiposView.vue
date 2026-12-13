<!--
  O QUE É: tela de tipos de lançamento, com abas Custo (CUSTO) e Retorno (RETORNO).
  POR QUE EXISTE: [Spec 03 seção 8] cadastro dos tipos usados nos lançamentos. A aba fica na URL
    (?direcao=CUSTO). Criar/editar abre um modal; a direção vem da aba.
  QUEM USA: rota /tipos. Admin edita; os outros papéis só leem.
  CONCEITOS:
    - [Vue] BaseTabs com defineModel ligado à query da URL (computed get/set).
    - [Vue] Pinia como cache: useTiposStore carrega uma vez e recarrega depois de salvar.
    - [Vue] BaseModal (Teleport) com formulário VeeValidate + Zod.
  VEJA TAMBÉM: docs/specs/03-tipos-de-lancamento.md, stores/tipos.ts.
-->
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import BaseBadge from '@/components/base/BaseBadge.vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseCheckbox from '@/components/base/BaseCheckbox.vue'
import BaseDataTable, { type ColunaTabela } from '@/components/base/BaseDataTable.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import BaseTabs from '@/components/base/BaseTabs.vue'
import BaseTextarea from '@/components/base/BaseTextarea.vue'
import { schemaTipoLancamento } from '@/schemas/tipoLancamento'
import { aplicarErros422, mensagemDoErro, statusHttp } from '@/services/api/erros'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { useTiposStore } from '@/stores/tipos'
import { ROTULO_DIRECAO, type Direcao, type TipoLancamento } from '@/types/lancamento'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const tiposStore = useTiposStore()
const notificacoes = useNotificacoesStore()
const podeEditar = computed(() => auth.temPapel('admin'))

const abas: { chave: Direcao; rotulo: string }[] = [
  { chave: 'CUSTO', rotulo: 'Custo' },
  { chave: 'RETORNO', rotulo: 'Retorno' },
]

// A aba ativa É a query string: recarregar a página ou mandar o link mantém a aba.
const abaAtiva = computed<Direcao>({
  get: () => (route.query.direcao === 'RETORNO' ? 'RETORNO' : 'CUSTO'),
  set: (direcao) => void router.replace({ query: { ...route.query, direcao } }),
})

const carregando = ref(false)
const erroCarga = ref<string | null>(null)

async function carregar(forcar = false): Promise<void> {
  carregando.value = true
  erroCarga.value = null
  try {
    await tiposStore.carregar(forcar)
  } catch {
    erroCarga.value = 'Não foi possível carregar os tipos.'
  } finally {
    carregando.value = false
  }
}
onMounted(() => carregar())

const colunas = computed<ColunaTabela<TipoLancamento>[]>(() => [
  { chave: 'nome', titulo: 'Nome' },
  { chave: 'descricao', titulo: 'Descrição', formatar: (t) => t.descricao ?? '—' },
  { chave: 'ativo', titulo: 'Situação' },
  ...(podeEditar.value
    ? [{ chave: 'acoes', titulo: 'Ações', tituloOculto: true, alinhamento: 'direita' as const }]
    : []),
])

// ---- Modal de criar/editar ----
const modalAberto = ref(false)
const emEdicao = ref<TipoLancamento | null>(null)

const { defineField, errors, handleSubmit, isSubmitting, setErrors, resetForm } = useForm({
  validationSchema: toTypedSchema(schemaTipoLancamento),
})
const [nome] = defineField('nome')
const [descricao] = defineField('descricao')
const [ativo] = defineField('ativo')
const descricaoTexto = computed({
  get: () => descricao.value ?? '',
  set: (v: string) => (descricao.value = v === '' ? null : v),
})

function abrir(tipo: TipoLancamento | null): void {
  emEdicao.value = tipo
  resetForm({
    values: {
      nome: tipo?.nome ?? '',
      direcao: tipo?.direcao ?? abaAtiva.value,
      descricao: tipo?.descricao ?? null,
      ativo: tipo?.ativo ?? true,
    },
  })
  modalAberto.value = true
}

const salvar = handleSubmit(async (dados) => {
  try {
    await tiposStore.salvar(dados, emEdicao.value?.id)
    notificacoes.sucesso(emEdicao.value ? 'Tipo atualizado.' : 'Tipo criado.')
    modalAberto.value = false
  } catch (erro) {
    if (!aplicarErros422(setErrors, erro)) {
      notificacoes.erro(mensagemDoErro(erro, 'Não foi possível salvar o tipo.'))
    }
  }
})

async function excluir(tipo: TipoLancamento): Promise<void> {
  if (!window.confirm(`Excluir o tipo "${tipo.nome}"?`)) {
    return
  }
  try {
    await tiposStore.excluir(tipo.id)
    notificacoes.sucesso('Tipo excluído.')
  } catch (erro) {
    // 409: o tipo já é usado em lançamentos (Spec 03 RN-04); a mensagem do backend explica.
    if (statusHttp(erro) === 409) {
      notificacoes.erro(mensagemDoErro(erro, 'Tipo em uso: desative em vez de excluir.'))
    }
  }
}

const mensagemVazio = computed(() =>
  abaAtiva.value === 'CUSTO'
    ? 'Nenhum tipo de custo cadastrado. Crie o primeiro.'
    : 'Nenhum tipo de retorno cadastrado. Crie o primeiro.',
)
</script>

<template>
  <section class="flex flex-col gap-4">
    <header class="flex items-center justify-between">
      <h1 class="text-2xl font-semibold text-slate-900">Tipos de lançamento</h1>
      <BaseButton v-if="podeEditar" @click="abrir(null)">
        Novo tipo de {{ ROTULO_DIRECAO[abaAtiva].toLowerCase() }}
      </BaseButton>
    </header>

    <BaseTabs v-model="abaAtiva" :abas="abas" rotulo="Direção do tipo">
      <template v-for="aba in abas" :key="aba.chave" #[aba.chave]>
        <BaseDataTable
          :colunas="colunas"
          :linhas="tiposStore.daDirecao(aba.chave)"
          :legenda="`Tipos de ${aba.rotulo.toLowerCase()}`"
          :carregando="carregando && !tiposStore.carregado"
          :erro="erroCarga"
          :mensagem-vazio="mensagemVazio"
          @tentar-de-novo="carregar(true)"
        >
          <template #cell-ativo="{ linha }">
            <BaseBadge :cor="linha.ativo ? 'verde' : 'cinza'">{{
              linha.ativo ? 'Ativo' : 'Inativo'
            }}</BaseBadge>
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
                @click="excluir(linha)"
              >
                Excluir
              </button>
            </div>
          </template>
        </BaseDataTable>
      </template>
    </BaseTabs>

    <BaseModal
      v-model:aberto="modalAberto"
      :titulo="emEdicao ? 'Editar tipo' : `Novo tipo de ${ROTULO_DIRECAO[abaAtiva].toLowerCase()}`"
    >
      <form id="form-tipo" class="flex flex-col gap-4" novalidate @submit="salvar">
        <BaseInput v-model="nome" label="Nome" obrigatorio :erro="errors.nome" />
        <BaseTextarea
          v-model="descricaoTexto"
          label="Descrição"
          :maximo="500"
          :erro="errors.descricao"
        />
        <BaseCheckbox v-model="ativo" label="Ativo" />
        <p v-if="errors.direcao" class="text-sm text-red-700">{{ errors.direcao }}</p>
      </form>
      <template #rodape>
        <BaseButton variante="secundario" @click="modalAberto = false">Cancelar</BaseButton>
        <BaseButton tipo="submit" form="form-tipo" :carregando="isSubmitting">Salvar</BaseButton>
      </template>
    </BaseModal>
  </section>
</template>
