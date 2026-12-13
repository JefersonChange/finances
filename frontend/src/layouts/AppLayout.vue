<!--
  O QUE É: moldura das telas internas: cabeçalho com o usuário, botão Sair e área da página.
  POR QUE EXISTE: toda tela logada compartilha o mesmo cabeçalho e menu. O menu completo (por papel)
    cresce a cada fase; na F0 só existe o Início.
  QUEM USA: rotas internas (src/router/index.ts).
  CONCEITOS:
    - [Vue] <RouterView>: a página da rota filha aparece dentro de <main>.
    - [Vue] Store no layout: o layout pode ler o store (a regra que proíbe isso vale só para components/base).
    - [Vue] ref: estado "saindo" para desabilitar o botão enquanto o logout acontece.
  VEJA TAMBÉM: src/stores/auth.ts, docs/frontend/ARQUITETURA.md.
-->
<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import BaseButton from '@/components/base/BaseButton.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()
const saindo = ref(false)

const rotuloPapel = { admin: 'Admin', revisor: 'Revisor', consulta: 'Consulta' } as const

async function sair(): Promise<void> {
  saindo.value = true
  try {
    await auth.sair()
  } finally {
    saindo.value = false
    await router.replace({ name: 'login' })
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-50">
    <header class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-3">
      <nav aria-label="Principal" class="flex items-center gap-6">
        <RouterLink
          :to="{ name: 'inicio' }"
          class="font-semibold text-blue-800 focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          Finances
        </RouterLink>
      </nav>
      <div v-if="auth.usuario" class="flex items-center gap-4">
        <span class="text-sm text-slate-700">
          {{ auth.usuario.name }}
          <span class="ml-1 rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600">
            {{ rotuloPapel[auth.usuario.papel] }}
          </span>
        </span>
        <BaseButton variante="secundario" :carregando="saindo" @click="sair">Sair</BaseButton>
      </div>
    </header>
    <main class="p-6">
      <RouterView />
    </main>
  </div>
</template>
