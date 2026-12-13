/**
 * O QUE É: chamadas HTTP da tela de Configurações MCP (Spec 12, seção 7).
 * POR QUE EXISTE: [Spec 13 RN-03] uma função tipada por operação; só services/api fala HTTP.
 * QUEM USA: views/configuracoes/ConfiguracoesMcpView.vue.
 * CONCEITOS:
 *   - Não há chamada para gerar token: pela Q12.4 isso é feito na máquina (`make mcp-token`).
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/McpController.php.
 */
import type { Paginado, RespostaResource } from '@/types/api'
import type { FiltrosLacunas, LacunaMcp, StatusMcp } from '@/types/mcp'
import { cliente } from './cliente'

export async function buscarStatusMcp(): Promise<StatusMcp> {
  const { data } = await cliente.get<RespostaResource<StatusMcp>>('/mcp/status')
  return data.data
}

/** Só admin (os outros papéis recebem 403). */
export async function listarLacunasMcp(filtros: FiltrosLacunas = {}): Promise<Paginado<LacunaMcp>> {
  const { data } = await cliente.get<Paginado<LacunaMcp>>('/mcp/lacunas', { params: filtros })
  return data
}
