<!--
  O QUE É: formulário de criar e editar item (só admin).
  POR QUE EXISTE: [Spec 02 seção 8] cadastro com validação imediata (Zod espelhando o
    FormRequest), erros 422 do backend nos campos e aviso de alterações não salvas.
  QUEM USA: rotas /itens/novo e /itens/:id/editar (meta.papeis = ['admin']).
  CONCEITOS:
    - [Vue] useForm (VeeValidate): valores, erros, "enviando" e "sujo" (meta.dirty) do formulário.
    - [Vue] useUnsavedChanges: pergunta antes de sair com alterações (onBeforeRouteLeave).
    - [Vue] v-autofocus: o primeiro campo já recebe o foco.
    - [Vue] useTemplateRef: foca o primeiro campo com erro depois de um 422.
    - [Spec 02 RN-07] O nome é texto livre e pode conter nome de pessoa; o masker não detecta
      nomes, por isso a dica "Evite dados pessoais no nome".
  VEJA TAMBÉM: schemas/item.ts, backend SalvarItemRequest, docs/specs/02-itens.md.
-->
<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef } from 'vue'
import { useRouter } from 'vue-router'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseCheckbox from '@/components/base/BaseCheckbox.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import BaseTextarea from '@/components/base/BaseTextarea.vue'
import { useUnsavedChanges } from '@/composables/useUnsavedChanges'
import { schemaItem } from '@/schemas/item'
import { aplicarErros422, mensagemDoErro } from '@/services/api/erros'
import { atualizarItem, buscarItem, criarItem } from '@/services/api/itens'
import { useNotificacoesStore } from '@/stores/notificacoes'

const props = defineProps<{ id?: string }>()
const router = useRouter()
const notificacoes = useNotificacoesStore()

const idNumerico = computed(() => (props.id ? Number(props.id) : null))
const editando = computed(() => idNumerico.value !== null)

const { defineField, errors, handleSubmit, isSubmitting, setErrors, resetForm, meta } = useForm({
  validationSchema: toTypedSchema(schemaItem),
  initialValues: { nome: '', descricao: null, ativo: true },
})
const [nome] = defineField('nome')
const [descricao] = defineField('descricao')
const [ativo] = defineField('ativo')

// Campo opcional: o textarea trabalha com texto; vazio vira null (o backend espera null).
const descricaoTexto = computed({
  get: () => descricao.value ?? '',
  set: (v: string) => (descricao.value = v === '' ? null : v),
})

const carregando = ref(false)
const erroCarga = ref('')
const campoNome = useTemplateRef<InstanceType<typeof BaseInput>>('campoNome')

const { liberar } = useUnsavedChanges(computed(() => meta.value.dirty))

onMounted(async () => {
  if (idNumerico.value === null) {
    return
  }
  carregando.value = true
  try {
    const item = await buscarItem(idNumerico.value)
    resetForm({ values: { nome: item.nome, descricao: item.descricao, ativo: item.ativo } })
  } catch {
    erroCarga.value = 'Não foi possível carregar o item.'
  } finally {
    carregando.value = false
  }
})

const salvar = handleSubmit(
  async (dados) => {
    try {
      const salvo =
        idNumerico.value === null
          ? await criarItem(dados)
          : await atualizarItem(idNumerico.value, dados)
      liberar()
      notificacoes.sucesso(editando.value ? 'Item atualizado.' : 'Item cadastrado.')
      await router.push({ name: 'item-detalhe', params: { id: salvo.id } })
    } catch (erro) {
      if (aplicarErros422(setErrors, erro)) {
        campoNome.value?.focar()
      } else {
        notificacoes.erro(mensagemDoErro(erro, 'Não foi possível salvar.'))
      }
    }
  },
  () => campoNome.value?.focar(),
)
</script>

<template>
  <section class="mx-auto flex max-w-2xl flex-col gap-4">
    <h1 class="text-2xl font-semibold text-slate-900">
      {{ editando ? 'Editar item' : 'Novo item' }}
    </h1>

    <div v-if="carregando" class="flex flex-col gap-3" aria-busy="true">
      <BaseSkeleton v-for="n in 3" :key="n" altura="2.5rem" />
    </div>
    <p v-else-if="erroCarga" role="alert" class="text-red-700">{{ erroCarga }}</p>

    <form
      v-else
      v-autofocus
      class="flex flex-col gap-4 rounded-lg bg-white p-6 shadow-sm"
      novalidate
      @submit="salvar"
    >
      <BaseInput
        ref="campoNome"
        v-model="nome"
        label="Nome"
        obrigatorio
        ajuda="Ex.: Cartão de crédito, Curso de inglês, Carro. Evite dados pessoais no nome."
        :erro="errors.nome"
      />
      <BaseTextarea
        v-model="descricaoTexto"
        label="Descrição"
        :maximo="500"
        :erro="errors.descricao"
      />
      <BaseCheckbox v-model="ativo" label="Ativo (aceita lançamentos novos)" />

      <div class="flex justify-end gap-2">
        <BaseButton variante="secundario" @click="router.back()">Cancelar</BaseButton>
        <BaseButton tipo="submit" :carregando="isSubmitting">Salvar</BaseButton>
      </div>
    </form>
  </section>
</template>
