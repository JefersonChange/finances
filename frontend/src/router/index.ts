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
          component: () => import('@/views/relatorios/DashboardView.vue'),
          meta: { titulo: 'Dashboard' },
        },
        {
          path: 'funcionarios',
          name: 'funcionarios',
          component: () => import('@/views/funcionarios/FuncionariosView.vue'),
          meta: { titulo: 'Funcionários' },
        },
        {
          path: 'funcionarios/novo',
          name: 'funcionario-novo',
          component: () => import('@/views/funcionarios/FuncionarioFormView.vue'),
          meta: { titulo: 'Novo funcionário', papeis: ['admin'] },
        },
        {
          path: 'funcionarios/:funcionarioId(\\d+)/custos',
          name: 'funcionario-custos',
          component: () => import('@/views/funcionarios/FuncionarioLancamentosView.vue'),
          props: true,
          meta: { titulo: 'Custos do funcionário', direcao: 'CUSTO' },
        },
        {
          path: 'funcionarios/:funcionarioId(\\d+)/custos/novo',
          name: 'funcionario-custo-novo',
          component: () => import('@/views/lancamentos/LancamentoFormView.vue'),
          props: (r) => ({
            funcionarioId: r.params.funcionarioId,
            direcao: 'CUSTO' as const,
          }),
          meta: { titulo: 'Novo custo', papeis: ['admin', 'revisor'], direcao: 'CUSTO' },
        },
        {
          path: 'funcionarios/:funcionarioId(\\d+)/custos/:id(\\d+)/editar',
          name: 'funcionario-custo-editar',
          component: () => import('@/views/lancamentos/LancamentoFormView.vue'),
          props: (r) => ({
            funcionarioId: r.params.funcionarioId,
            direcao: 'CUSTO' as const,
            id: r.params.id,
          }),
          meta: { titulo: 'Editar custo', papeis: ['admin', 'revisor'], direcao: 'CUSTO' },
        },
        {
          path: 'funcionarios/:funcionarioId(\\d+)/retornos',
          name: 'funcionario-retornos',
          component: () => import('@/views/funcionarios/FuncionarioLancamentosView.vue'),
          props: true,
          meta: { titulo: 'Retornos do funcionário', direcao: 'RETORNO' },
        },
        {
          path: 'funcionarios/:funcionarioId(\\d+)/retornos/novo',
          name: 'funcionario-retorno-novo',
          component: () => import('@/views/lancamentos/LancamentoFormView.vue'),
          props: (r) => ({
            funcionarioId: r.params.funcionarioId,
            direcao: 'RETORNO' as const,
          }),
          meta: { titulo: 'Novo retorno', papeis: ['admin', 'revisor'], direcao: 'RETORNO' },
        },
        {
          path: 'funcionarios/:funcionarioId(\\d+)/retornos/:id(\\d+)/editar',
          name: 'funcionario-retorno-editar',
          component: () => import('@/views/lancamentos/LancamentoFormView.vue'),
          props: (r) => ({
            funcionarioId: r.params.funcionarioId,
            direcao: 'RETORNO' as const,
            id: r.params.id,
          }),
          meta: { titulo: 'Editar retorno', papeis: ['admin', 'revisor'], direcao: 'RETORNO' },
        },
        {
          path: 'funcionarios/:id(\\d+)/editar',
          name: 'funcionario-editar',
          component: () => import('@/views/funcionarios/FuncionarioFormView.vue'),
          props: true,
          meta: { titulo: 'Editar funcionário', papeis: ['admin'] },
        },
        {
          path: 'funcionarios/:id(\\d+)',
          name: 'funcionario-detalhe',
          component: () => import('@/views/funcionarios/FuncionarioDetalheView.vue'),
          // props: true → o parâmetro :id chega como prop da view (mais fácil de testar).
          props: true,
          meta: { titulo: 'Funcionário' },
        },
        {
          path: 'tipos',
          name: 'tipos',
          component: () => import('@/views/tipos/TiposView.vue'),
          meta: { titulo: 'Tipos de lançamento' },
        },
        {
          path: 'lancamentos',
          redirect: { name: 'funcionarios' },
        },
        {
          path: 'lancamentos/:caminho(.*)*',
          redirect: { name: 'funcionarios' },
        },
        {
          path: 'documentos',
          name: 'documentos',
          component: () => import('@/views/documentos/DocumentosFilaView.vue'),
          meta: { titulo: 'Documentos' },
        },
        {
          path: 'documentos/enviar',
          name: 'documentos-enviar',
          component: () => import('@/views/documentos/DocumentosEnvioView.vue'),
          meta: { titulo: 'Anexar comprovantes', papeis: ['admin', 'revisor'] },
        },
        {
          path: 'documentos/:id(\\d+)/revisao',
          name: 'documento-revisao',
          component: () => import('@/views/documentos/RevisaoView.vue'),
          props: true,
          meta: { titulo: 'Revisão do documento', papeis: ['admin', 'revisor'] },
        },
        {
          path: 'relatorios',
          name: 'relatorios',
          component: () => import('@/views/relatorios/RelatoriosView.vue'),
          meta: { titulo: 'Relatórios' },
        },
        {
          path: 'recorrencias',
          redirect: { name: 'funcionarios' },
        },
        {
          path: 'funcionarios/:funcionarioId(\\d+)/gastos/:caminho(.*)*',
          redirect: (para) => ({
            path: `/funcionarios/${String(para.params.funcionarioId)}/custos`,
          }),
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
