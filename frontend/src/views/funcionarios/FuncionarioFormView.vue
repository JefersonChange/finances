<!--
  O QUE É: formulário de criar e editar funcionário (só admin).
  POR QUE EXISTE: [Spec 02 seção 8] cadastro com validação imediata (Zod espelhando o
    FormRequest), máscara de CPF, erros 422 do backend nos campos e aviso de alterações não salvas.
  QUEM USA: rotas /funcionarios/novo e /funcionarios/:id/editar (meta.papeis = ['admin']).
  CONCEITOS:
    - [Vue] useForm (VeeValidate): valores, erros, "enviando" e "sujo" (meta.dirty) do formulário.
    - [Vue] useUnsavedChanges: pergunta antes de sair com alterações (onBeforeRouteLeave).
    - [Vue] v-autofocus: o primeiro campo já recebe o foco.
    - [Vue] useTemplateRef: foca o primeiro campo com erro depois de um 422.
  VEJA TAMBÉM: schemas/funcionario.ts, backend SalvarFuncionarioRequest.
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
import { useUnsavedChanges } from '@/composables/useUnsavedChanges'
import { schemaFuncionario } from '@/schemas/funcionario'
import { aplicarErros422, mensagemDoErro } from '@/services/api/erros'
import {
  atualizarFuncionario,
  buscarFuncionario,
  criarFuncionario,
} from '@/services/api/funcionarios'
import { useNotificacoesStore } from '@/stores/notificacoes'
import { mascararCpfAoDigitar } from '@/utils/cpf'

const props = defineProps<{ id?: string }>()
const router = useRouter()
const notificacoes = useNotificacoesStore()

const idNumerico = computed(() => (props.id ? Number(props.id) : null))
const editando = computed(() => idNumerico.value !== null)

const { defineField, errors, handleSubmit, isSubmitting, setErrors, resetForm, meta } = useForm({
  validationSchema: toTypedSchema(schemaFuncionario),
  initialValues: {
    nome: '',
    cpf: '',
    cargo: '',
    centro_custo: null,
    admitido_em: '',
    desligado_em: null,
    ativo: true,
  },
})
const [nome] = defineField('nome')
const [cpf] = defineField('cpf')
const [cargo] = defineField('cargo')
const [centroCusto] = defineField('centro_custo')
const [admitidoEm] = defineField('admitido_em')
const [desligadoEm] = defineField('desligado_em')
const [ativo] = defineField('ativo')

// Campos opcionais: o input trabalha com texto; vazio vira null (o backend espera null).
const centroCustoTexto = computed({
  get: () => centroCusto.value ?? '',
  set: (v: string) => (centroCusto.value = v === '' ? null : v),
})
const desligadoEmTexto = computed({
  get: () => desligadoEm.value ?? '',
  set: (v: string) => (desligadoEm.value = v === '' ? null : v),
})
const cpfComMascara = computed({
  get: () => cpf.value ?? '',
  set: (v: string) => (cpf.value = mascararCpfAoDigitar(v)),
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
    const f = await buscarFuncionario(idNumerico.value)
    resetForm({
      values: {
        nome: f.nome,
        cpf: f.cpf,
        cargo: f.cargo,
        centro_custo: f.centro_custo,
        admitido_em: f.admitido_em,
        desligado_em: f.desligado_em,
        ativo: f.ativo,
      },
    })
  } catch {
    erroCarga.value = 'Não foi possível carregar o funcionário.'
  } finally {
    carregando.value = false
  }
})

const salvar = handleSubmit(
  async (dados) => {
    try {
      const salvo =
        idNumerico.value === null
          ? await criarFuncionario(dados)
          : await atualizarFuncionario(idNumerico.value, dados)
      liberar()
      notificacoes.sucesso(editando.value ? 'Funcionário atualizado.' : 'Funcionário cadastrado.')
      await router.push({ name: 'funcionario-detalhe', params: { id: salvo.id } })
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
      {{ editando ? 'Editar funcionário' : 'Novo funcionário' }}
    </h1>

    <div v-if="carregando" class="flex flex-col gap-3" aria-busy="true">
      <BaseSkeleton v-for="n in 5" :key="n" altura="2.5rem" />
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
        label="Nome completo"
        obrigatorio
        :erro="errors.nome"
      />
      <div class="grid gap-4 sm:grid-cols-2">
        <BaseInput
          v-model="cpfComMascara"
          label="CPF"
          obrigatorio
          inputmode="numeric"
          autocomplete="off"
          :erro="errors.cpf"
        />
        <BaseInput v-model="cargo" label="Cargo" obrigatorio :erro="errors.cargo" />
      </div>
      <BaseInput
        v-model="centroCustoTexto"
        label="Centro de custo"
        ajuda="Texto livre, por exemplo: Comercial"
        :erro="errors.centro_custo"
      />
      <div class="grid gap-4 sm:grid-cols-2">
        <BaseInput
          v-model="admitidoEm"
          label="Admissão"
          tipo="date"
          obrigatorio
          :erro="errors.admitido_em"
        />
        <BaseInput
          v-model="desligadoEmTexto"
          label="Desligamento"
          tipo="date"
          :erro="errors.desligado_em"
        />
      </div>
      <BaseCheckbox v-model="ativo" label="Ativo" />

      <div class="flex justify-end gap-2">
        <BaseButton variante="secundario" @click="router.back()">Cancelar</BaseButton>
        <BaseButton tipo="submit" :carregando="isSubmitting">Salvar</BaseButton>
      </div>
    </form>
  </section>
</template>
