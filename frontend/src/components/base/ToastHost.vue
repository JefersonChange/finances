<!--
  O QUE É: área fixa no canto da tela onde as notificações aparecem.
  POR QUE EXISTE: [Spec 13 RN-12] uma única região `aria-live="polite"`: o leitor de tela anuncia
    cada notificação nova sem tirar o foco do que a pessoa está fazendo.
  QUEM USA: AppLayout (passa a lista do useNotificacoesStore por props; o componente base não lê
    o store, Spec 13 RN-02).
  CONCEITOS:
    - [Vue] Teleport: a área fica no <body>, acima de tudo, inclusive de modais.
    - [Vue] TransitionGroup: cada notificação entra e sai animada.
-->
<script setup lang="ts">
import BaseToast, { type TipoToast } from './BaseToast.vue'

export interface ItemToast {
  id: number
  tipo: TipoToast
  mensagem: string
  rotuloAcao?: string
  acao?: () => void
}

const props = defineProps<{ itens: ItemToast[] }>()
const emit = defineEmits<{ fechar: [id: number] }>()

function executarAcao(item: ItemToast): void {
  item.acao?.()
  emit('fechar', item.id)
}
</script>

<template>
  <Teleport to="body">
    <div
      aria-live="polite"
      aria-relevant="additions"
      class="pointer-events-none fixed right-4 bottom-4 z-50 flex flex-col gap-2"
    >
      <TransitionGroup
        enter-active-class="transition duration-200"
        leave-active-class="transition duration-200"
        enter-from-class="translate-y-2 opacity-0"
        leave-to-class="opacity-0"
      >
        <BaseToast
          v-for="item in props.itens"
          :key="item.id"
          :tipo="item.tipo"
          :mensagem="item.mensagem"
          :rotulo-acao="item.rotuloAcao"
          @fechar="emit('fechar', item.id)"
          @acao="executarAcao(item)"
        />
      </TransitionGroup>
    </div>
  </Teleport>
</template>
