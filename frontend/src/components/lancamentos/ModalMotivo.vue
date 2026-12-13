<!--
  O QUE É: modal que pede o motivo para rejeitar ou desaprovar um lançamento.
  POR QUE EXISTE: [Spec 04 RN-05/RN-17] rejeitar e desaprovar exigem motivo (3 a 500 caracteres);
    o motivo fica registrado no lançamento e na auditoria.
  QUEM USA: FuncionarioLancamentosView.
  CONCEITOS: [Vue] defineModel('aberto'), defineEmits tipado com o motivo validado.
-->
<script setup lang="ts">
import { ref, watch } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import BaseTextarea from '@/components/base/BaseTextarea.vue'
import { schemaMotivo } from '@/schemas/lancamento'

const props = defineProps<{
  titulo: string
  rotuloConfirmar: string
  enviando?: boolean
  erroApi?: string
}>()
const aberto = defineModel<boolean>('aberto', { default: false })
const emit = defineEmits<{ confirmar: [motivo: string] }>()

const motivo = ref('')
const erro = ref('')

watch(aberto, (estaAberto) => {
  if (estaAberto) {
    motivo.value = ''
    erro.value = ''
  }
})

function confirmar(): void {
  const resultado = schemaMotivo.safeParse({ motivo: motivo.value })
  if (!resultado.success) {
    erro.value = resultado.error.issues[0]?.message ?? 'Motivo inválido.'
    return
  }
  emit('confirmar', resultado.data.motivo)
}
</script>

<template>
  <BaseModal v-model:aberto="aberto" :titulo="props.titulo" tamanho="pequeno">
    <form id="form-motivo" novalidate @submit.prevent="confirmar">
      <BaseTextarea
        v-model.trim="motivo"
        label="Motivo"
        obrigatorio
        :maximo="500"
        :erro="erro || props.erroApi"
      />
    </form>
    <template #rodape>
      <BaseButton variante="secundario" @click="aberto = false">Cancelar</BaseButton>
      <BaseButton tipo="submit" form="form-motivo" variante="perigo" :carregando="props.enviando">
        {{ props.rotuloConfirmar }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
