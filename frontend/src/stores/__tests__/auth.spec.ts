/**
 * PROVA: o store de auth guarda o usuário, trata 401 como "ninguém logado" e esquece o usuário no logout.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { erroHttp } from '@/services/api/__tests__/erroHttp'
import { useAuthStore } from '../auth'
import * as apiAuth from '@/services/api/auth'
import type { Usuario } from '@/types/usuario'

vi.mock('@/services/api/auth')

const ana: Usuario = { id: 1, name: 'Ana Teste', email: 'ana@exemplo.test', papel: 'revisor' }

describe('useAuthStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.resetAllMocks()
  })

  it('entrar guarda o usuário e marca a sessão como verificada', async () => {
    vi.mocked(apiAuth.entrar).mockResolvedValue(ana)
    const auth = useAuthStore()

    await auth.entrar({ email: ana.email, password: 'x' })

    expect(auth.usuario).toEqual(ana)
    expect(auth.autenticado).toBe(true)
    expect(auth.temPapel('revisor', 'admin')).toBe(true)
    expect(auth.temPapel('admin')).toBe(false)
  })

  it('carregarSessao com 401 significa "ninguém logado", não erro', async () => {
    vi.mocked(apiAuth.buscarUsuarioAtual).mockRejectedValue(erroHttp(401))
    const auth = useAuthStore()

    await auth.carregarSessao()

    expect(auth.usuario).toBeNull()
    expect(auth.verificado).toBe(true)
  })

  it('carregarSessao repassa erros que não são 401 (ex.: API fora do ar)', async () => {
    vi.mocked(apiAuth.buscarUsuarioAtual).mockRejectedValue(new Error('rede'))
    const auth = useAuthStore()

    await expect(auth.carregarSessao()).rejects.toThrow('rede')
  })

  it('sair esquece o usuário mesmo se a API falhar', async () => {
    vi.mocked(apiAuth.entrar).mockResolvedValue(ana)
    vi.mocked(apiAuth.sair).mockRejectedValue(new Error('rede'))
    const auth = useAuthStore()
    await auth.entrar({ email: ana.email, password: 'x' })

    await expect(auth.sair()).rejects.toThrow('rede')

    expect(auth.usuario).toBeNull()
  })
})
