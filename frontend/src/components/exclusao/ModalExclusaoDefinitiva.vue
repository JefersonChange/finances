<!--
  O QUE É: confirmação de exclusão definitiva, com um checkbox obrigatório.
  POR QUE EXISTE: Spec 02 RN-04 / Spec 16 RN-07. Apagar item ou grupo também apaga lançamentos
    e comprovantes. O checkbox força a pessoa a ler isso; o botão Excluir só liga depois.
  QUEM USA: ItensView, ItemDetalheView, GruposView.
  CONCEITOS:
    - [Vue] BaseModal + BaseCheckbox. Sem store e sem service: quem chama é quem fala com a API.
  VEJA TAMBÉM: backend ConfirmarExclusaoDefinitivaRequest.
-->
<script setup lang="ts">
import { ref, watch } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseCheckbox from '@/components/base/BaseCheckbox.vue'
import BaseModal from '@/components/base/BaseModal.vue'

const props = defineProps<{
  aberto: boolean
  titulo: string
  nome: string
  /** Frase sobre o que some junto (lançamentos, comprovantes, itens do grupo...). */
  oQueSome: string
}>()

const emit = defineEmits<{
  'update:aberto': [valor: boolean]
  confirmado: []
}>()

const entendeu = ref(false)

watch(
  () => props.aberto,
  (aberto) => {
    if (aberto) {
      entendeu.value = false
    }
  },
)

const textoCheckbox =
  'Entendi: essa exclusão é permanente. Os dados somem do sistema e não dá para recuperar depois, nem por backup da aplicação.'
</script>

<template>
  <BaseModal
    :aberto="props.aberto"
    :titulo="props.titulo"
    tamanho="medio"
    :fechar-ao-clicar-fora="false"
    @update:aberto="emit('update:aberto', $event)"
  >
    <div class="flex flex-col gap-3 text-slate-800">
      <p>
        Você está prestes a excluir <strong>{{ props.nome }}</strong
        >.
      </p>
      <p>{{ props.oQueSome }}</p>
      <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-950">
        Relatórios, o MCP e a linha do tempo deixam de ver esses números. Lançamentos de mês já
        fechado não são apagados: nesse caso a exclusão é recusada e o cadastro continua.
      </p>
      <BaseCheckbox v-model="entendeu" :label="textoCheckbox" />
    </div>
    <template #rodape>
      <BaseButton variante="secundario" @click="emit('update:aberto', false)">Cancelar</BaseButton>
      <BaseButton variante="perigo" :desabilitado="!entendeu" @click="emit('confirmado')">
        Excluir de vez
      </BaseButton>
    </template>
  </BaseModal>
</template>
