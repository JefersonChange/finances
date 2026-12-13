<!--
  O QUE É: moldura das telas internas: menu lateral (por papel), cabeçalho com o usuário e Sair,
    área da página e a região de notificações.
  POR QUE EXISTE: [Spec 13 seção 8] toda tela logada compartilha menu e cabeçalho; o menu mostra só
    o que o papel pode abrir (o backend continua sendo quem protege, com 403).
  QUEM USA: rotas internas (src/router/index.ts).
  CONCEITOS:
    - [Vue] <RouterView v-slot>: recebe o componente da página para envolvê-lo em KeepAlive.
    - [Vue] KeepAlive: as listas (Funcionários, Lançamentos, Documentos) ficam guardadas em memória ao abrir um
      detalhe; ao voltar, filtros, página e rolagem continuam iguais. `include` usa o nome do
      componente (o nome do arquivo .vue).
    - [Vue] ErrorBoundary (onErrorCaptured): erro numa página não derruba menu e cabeçalho.
    - [Vue] Store no layout: o layout pode ler stores (a proibição vale só para components/base).
  VEJA TAMBÉM: src/stores/auth.ts, src/stores/notificacoes.ts, docs/frontend/ARQUITETURA.md.
-->
<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter, type RouteLocationNormalizedLoaded, type RouteLocationRaw } from 'vue-router'
import BaseButton from '@/components/base/BaseButton.vue'
import ErrorBoundary from '@/components/base/ErrorBoundary.vue'
import ToastHost from '@/components/base/ToastHost.vue'
import { useAuthStore } from '@/stores/auth'
import { useNotificacoesStore } from '@/stores/notificacoes'
import type { Papel } from '@/types/usuario'

const auth = useAuthStore()
const notificacoes = useNotificacoesStore()
const router = useRouter()
const saindo = ref(false)

const rotuloPapel = { admin: 'Admin', revisor: 'Revisor', consulta: 'Consulta' } as const

interface ItemMenu {
  rotulo: string
  destino: RouteLocationRaw
  papeis?: Papel[]
}

/** Itens do menu. Cada fase acrescenta os seus (Documentos na F3, Relatórios na F5...). */
const itensMenu: ItemMenu[] = [
  { rotulo: 'Dashboard', destino: { name: 'inicio' } },
  { rotulo: 'Relatórios', destino: { name: 'relatorios' } },
  { rotulo: 'Documentos', destino: { name: 'documentos' } },
  {
    rotulo: 'Enviar documentos',
    destino: { name: 'documentos-enviar' },
    papeis: ['admin', 'revisor'],
  },
  { rotulo: 'Lançamentos', destino: { name: 'lancamentos' } },
  { rotulo: 'Recorrências', destino: { name: 'recorrencias' }, papeis: ['admin', 'revisor'] },
  { rotulo: 'Funcionários', destino: { name: 'funcionarios' } },
  { rotulo: 'Tipos de lançamento', destino: { name: 'tipos' } },
]

const menuVisivel = computed(() => itensMenu.filter((i) => !i.papeis || auth.temPapel(...i.papeis)))

/** Listas guardadas pelo KeepAlive (nome do componente = nome do arquivo). */
const listasEmCache = ['FuncionariosView', 'LancamentosView', 'DocumentosFilaView']
const rotasDeLista = new Set(['funcionarios', 'lancamentos', 'documentos'])

/**
 * Chave da página: listas usam o nome da rota (mudar filtro na URL não recria a lista); as outras
 * usam o caminho completo (ir de /lancamentos/1/editar para /lancamentos/2/editar recria o form).
 */
function chaveDaPagina(rota: RouteLocationNormalizedLoaded): string {
  return rotasDeLista.has(String(rota.name)) ? String(rota.name) : rota.path
}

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
  <div class="flex min-h-screen bg-slate-50">
    <aside class="w-56 shrink-0 border-r border-slate-200 bg-white">
      <RouterLink
        :to="{ name: 'inicio' }"
        class="block px-6 py-4 text-lg font-semibold text-blue-800 focus-visible:outline-2 focus-visible:outline-blue-600"
      >
        Finances
      </RouterLink>
      <nav aria-label="Principal">
        <ul class="flex flex-col gap-1 px-3">
          <li v-for="item in menuVisivel" :key="item.rotulo">
            <RouterLink
              :to="item.destino"
              class="block rounded-md px-3 py-2 text-sm text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-blue-600"
              active-class="bg-blue-50 font-medium text-blue-800"
              :exact-active-class="
                item.rotulo === 'Início' ? 'bg-blue-50 font-medium text-blue-800' : undefined
              "
            >
              {{ item.rotulo }}
            </RouterLink>
          </li>
        </ul>
      </nav>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
      <header class="flex items-center justify-end border-b border-slate-200 bg-white px-6 py-3">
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
        <!-- [Vue] RouterView com slot + KeepAlive: listas preservadas ao navegar. -->
        <RouterView v-slot="{ Component, route }">
          <ErrorBoundary>
            <KeepAlive :include="listasEmCache">
              <component :is="Component" :key="chaveDaPagina(route)" />
            </KeepAlive>
          </ErrorBoundary>
        </RouterView>
      </main>
    </div>

    <ToastHost :itens="notificacoes.itens" @fechar="notificacoes.fechar" />
  </div>
</template>
