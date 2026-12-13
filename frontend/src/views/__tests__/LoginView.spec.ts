/**
 * PROVA: [Spec 01 seção 8] estados da tela de login: erro de campo vindo do 422 e mensagem do 429.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { erroHttp } from '@/services/api/__tests__/erroHttp'
import LoginView from '../LoginView.vue'
import * as apiAuth from '@/services/api/auth'

vi.mock('@/services/api/auth')

async function montar() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'inicio', component: { template: '<p>início</p>' } },
      { path: '/login', name: 'login', component: LoginView },
    ],
  })
  await router.push('/login')
  const wrapper = mount(LoginView, { global: { plugins: [router] } })
  return { wrapper, router }
}

async function preencherEEnviar(wrapper: Awaited<ReturnType<typeof montar>>['wrapper']) {
  const [email, senha] = wrapper.findAll('input')
  await email!.setValue('ana@exemplo.test')
  await senha!.setValue('qualquer')
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('LoginView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.resetAllMocks()
  })

  it('mostra o erro do 422 no campo e-mail', async () => {
    vi.mocked(apiAuth.entrar).mockRejectedValue(
      erroHttp(422, { errors: { email: ['E-mail ou senha incorretos.'] } }),
    )
    const { wrapper } = await montar()

    await preencherEEnviar(wrapper)

    // A VeeValidate valida de forma assíncrona: vi.waitFor repete a verificação até passar
    // (ou até o tempo limite), sem depender de quantas "voltas" de promises ela leva.
    await vi.waitFor(() => expect(wrapper.text()).toContain('E-mail ou senha incorretos.'))
  })

  it('mostra aviso de muitas tentativas no 429', async () => {
    vi.mocked(apiAuth.entrar).mockRejectedValue(erroHttp(429, {}))
    const { wrapper } = await montar()

    await preencherEEnviar(wrapper)

    await vi.waitFor(() =>
      expect(wrapper.get('[role="alert"]').text()).toContain('Muitas tentativas'),
    )
  })

  it('no sucesso vai para o início', async () => {
    vi.mocked(apiAuth.entrar).mockResolvedValue({
      id: 1,
      name: 'Ana',
      email: 'ana@exemplo.test',
      papel: 'admin',
    })
    const { wrapper, router } = await montar()

    await preencherEEnviar(wrapper)

    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('inicio'))
  })

  it('valida no front antes de chamar a API', async () => {
    const { wrapper } = await montar()

    await wrapper.get('form').trigger('submit')

    await vi.waitFor(() => expect(wrapper.text()).toContain('Informe o e-mail.'))
    expect(apiAuth.entrar).not.toHaveBeenCalled()
  })
})
