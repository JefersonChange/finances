/**
 * PROVA: [Spec 01 seção 8, Spec 13 seção 3] o guard leva ao login quem não está logado
 * (guardando o destino), bloqueia papel errado e deixa passar quem pode.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import type { RouteLocationNormalized, RouteMeta } from 'vue-router'
import { verificarAcesso } from '../index'
import { useAuthStore } from '@/stores/auth'
import * as apiAuth from '@/services/api/auth'

vi.mock('@/services/api/auth')

function destino(name: string, meta: RouteMeta = {}, fullPath = '/x'): RouteLocationNormalized {
  return { name, meta, fullPath } as RouteLocationNormalized
}

describe('verificarAcesso', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.resetAllMocks()
  })

  it('manda para o login com ?redirect quando não há sessão', async () => {
    useAuthStore().limpar()

    expect(await verificarAcesso(destino('inicio', {}, '/funcionarios?ativo=1'))).toEqual({
      name: 'login',
      query: { redirect: '/funcionarios?ativo=1' },
    })
  })

  it('na primeira navegação pergunta ao backend se existe sessão', async () => {
    vi.mocked(apiAuth.buscarUsuarioAtual).mockResolvedValue({
      id: 1,
      name: 'A',
      email: 'a@exemplo.test',
      papel: 'revisor',
    })

    expect(await verificarAcesso(destino('inicio'))).toBe(true)
    expect(apiAuth.buscarUsuarioAtual).toHaveBeenCalledOnce()
  })

  it('deixa a rota pública passar sem sessão', async () => {
    useAuthStore().limpar()
    expect(await verificarAcesso(destino('login', { publica: true }))).toBe(true)
  })

  it('quem já está logado e abre /login vai para o início', async () => {
    const auth = useAuthStore()
    auth.usuario = { id: 1, name: 'A', email: 'a@exemplo.test', papel: 'consulta' }
    auth.verificado = true
    expect(await verificarAcesso(destino('login', { publica: true }))).toEqual({ name: 'inicio' })
  })

  it('bloqueia papel sem permissão e libera o papel certo', async () => {
    const auth = useAuthStore()
    auth.usuario = { id: 1, name: 'A', email: 'a@exemplo.test', papel: 'consulta' }
    auth.verificado = true

    expect(await verificarAcesso(destino('auditoria', { papeis: ['admin'] }))).toEqual({
      name: 'sem-permissao',
    })

    auth.usuario = { ...auth.usuario, papel: 'admin' }
    expect(await verificarAcesso(destino('auditoria', { papeis: ['admin'] }))).toBe(true)
  })
})
