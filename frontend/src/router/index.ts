/**
 * O QUE É: as rotas da SPA e o guard global de autenticação e papéis.
 * POR QUE EXISTE: decide qual tela aparece em cada URL e quem pode vê-la (Spec 01 seção 3,
 *   Spec 13 seção 3). O guard só melhora a experiência: quem protege os dados é o backend (403).
 * QUEM USA: main.ts (app.use(router)).
 * CONCEITOS:
 *   - [Vue] Lazy routes: `component: () => import(...)` só baixa o código da tela quando ela é aberta.
 *   - [Vue] meta: dados livres por rota (`publica`, `papeis`, `titulo`) lidos pelo guard.
 *   - [Vue] beforeEach: roda antes de toda navegação; devolver uma rota = redirecionar.
 *   - Rotas aninhadas: as filhas aparecem dentro do <RouterView> do layout pai.
 * VEJA TAMBÉM: src/types/router.d.ts (tipo do meta), src/stores/auth.ts.
 */
import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      component: () => import('@/layouts/AuthLayout.vue'),
      children: [
        {
          path: '',
          name: 'login',
          component: () => import('@/views/LoginView.vue'),
          meta: { publica: true, titulo: 'Entrar' },
        },
      ],
    },
    {
      path: '/',
      component: () => import('@/layouts/AppLayout.vue'),
      children: [
        {
          path: '',
          name: 'inicio',
          component: () => import('@/views/InicioView.vue'),
          meta: { titulo: 'Início' },
        },
        {
          path: 'sem-permissao',
          name: 'sem-permissao',
          component: () => import('@/views/SemPermissaoView.vue'),
          meta: { titulo: 'Sem permissão' },
        },
      ],
    },
    {
      path: '/:caminho(.*)*',
      name: 'nao-encontrado',
      component: () => import('@/views/NaoEncontradoView.vue'),
      meta: { publica: true, titulo: 'Página não encontrada' },
    },
  ],
})

/**
 * Regra de acesso, separada do router para poder ser testada sozinha.
 * Devolve `true` (pode seguir) ou a rota para onde redirecionar.
 */
export async function verificarAcesso(destino: RouteLocationNormalized) {
  const auth = useAuthStore()

  if (!auth.verificado) {
    await auth.carregarSessao()
  }

  if (destino.meta.publica) {
    // Quem já está logado e abre /login vai direto para o início.
    return destino.name === 'login' && auth.autenticado ? { name: 'inicio' } : true
  }

  if (!auth.autenticado) {
    // Guarda para onde a pessoa queria ir; depois do login ela volta para lá.
    return { name: 'login', query: { redirect: destino.fullPath } }
  }

  const papeis = destino.meta.papeis
  if (papeis && !auth.temPapel(...papeis)) {
    return { name: 'sem-permissao' }
  }

  return true
}

router.beforeEach(verificarAcesso)

router.afterEach((destino) => {
  document.title = destino.meta.titulo ? `${destino.meta.titulo} · Finances` : 'Finances'
})

export default router
