/**
 * PROVA: [Spec 12 seção 8] tela de Configurações MCP: status ligado (usuário e papel), desligado
 *   com o que falta, erro com "tentar de novo", passo a passo com a URL do backend, lacunas só para
 *   admin, e o token nunca aparece (só "Configurado").
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { erroHttp } from '@/services/api/__tests__/erroHttp'
import * as apiMcp from '@/services/api/mcp'
import { useAuthStore } from '@/stores/auth'
import type { StatusMcp } from '@/types/mcp'
import type { Papel } from '@/types/usuario'
import ConfiguracoesMcpView from '../ConfiguracoesMcpView.vue'

vi.mock('@/services/api/mcp')

const LIGADO: StatusMcp = {
  ativo: true,
  usuario: { id: 4, name: 'Assistente MCP', papel: 'revisor' },
  token_configurado: true,
  url: 'http://localhost:8000/mcp',
}

const LACUNAS = {
  data: [
    {
      id: 1,
      pergunta: 'Quanto o CPF [CPF] recebeu?',
      contexto: null,
      criado_em: '2026-12-10T10:00:00-03:00',
    },
  ],
  meta: { current_page: 1, last_page: 1, per_page: 50, total: 1, from: 1, to: 1 },
}

async function montar(papel: Papel) {
  useAuthStore().usuario = { id: 1, name: 'Pessoa Teste', email: 'teste@exemplo.test', papel }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/configuracoes/mcp', name: 'configuracoes-mcp', component: ConfiguracoesMcpView }],
  })
  await router.push('/configuracoes/mcp')
  const wrapper = mount(ConfiguracoesMcpView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('ConfiguracoesMcpView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.resetAllMocks()
  })

  it('ligado: mostra em nome de quem age, o papel e a URL; nunca um token', async () => {
    vi.mocked(apiMcp.buscarStatusMcp).mockResolvedValue(LIGADO)
    const wrapper = await montar('consulta')

    expect(wrapper.text()).toContain('Ligado')
    expect(wrapper.text()).toContain('Assistente MCP (Revisor)')
    expect(wrapper.text()).toContain('Configurado')
    expect(wrapper.text()).toContain('http://localhost:8000/mcp')
    expect(wrapper.text()).toContain('make mcp-token')
    expect(wrapper.text()).not.toMatch(/[0-9a-f]{64}/)
  })

  it('desligado: explica o que falta (usuário e token)', async () => {
    vi.mocked(apiMcp.buscarStatusMcp).mockResolvedValue({
      ...LIGADO,
      ativo: false,
      usuario: null,
      token_configurado: false,
    })
    vi.mocked(apiMcp.listarLacunasMcp).mockResolvedValue({ ...LACUNAS, data: [] })
    const wrapper = await montar('admin')

    expect(wrapper.text()).toContain('Desligado')
    expect(wrapper.text()).toContain('MCP desligado. Para ligar:')
    expect(wrapper.text()).toContain('MCP_USUARIO_EMAIL')
    expect(wrapper.text()).toContain('Gere o token com make mcp-token.')
  })

  it('erro: mostra a mensagem e tenta de novo', async () => {
    vi.mocked(apiMcp.buscarStatusMcp).mockRejectedValueOnce(erroHttp(500, {}))
    const wrapper = await montar('revisor')
    expect(wrapper.text()).toContain('Não foi possível carregar o status do MCP.')

    vi.mocked(apiMcp.buscarStatusMcp).mockResolvedValue(LIGADO)
    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Ligado')
  })

  it('admin vê a tabela de lacunas (já mascaradas)', async () => {
    vi.mocked(apiMcp.buscarStatusMcp).mockResolvedValue(LIGADO)
    vi.mocked(apiMcp.listarLacunasMcp).mockResolvedValue(LACUNAS)
    const wrapper = await montar('admin')

    expect(wrapper.find('#titulo-lacunas').exists()).toBe(true)
    expect(wrapper.text()).toContain('Quanto o CPF [CPF] recebeu?')
  })

  it.each<Papel>(['revisor', 'consulta'])('%s não vê as lacunas nem chama a API delas', async (papel) => {
    vi.mocked(apiMcp.buscarStatusMcp).mockResolvedValue(LIGADO)
    const wrapper = await montar(papel)

    expect(wrapper.find('#titulo-lacunas').exists()).toBe(false)
    expect(apiMcp.listarLacunasMcp).not.toHaveBeenCalled()
  })
})
