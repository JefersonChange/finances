/**
 * O QUE É: formatos da API da tela de Configurações MCP (Spec 12, seções 7 e 8).
 * POR QUE EXISTE: [Spec 13 RN-03] tipos espelham os Resources do Laravel.
 * QUEM USA: services/api/mcp.ts, views/configuracoes/ConfiguracoesMcpView.vue.
 * CONCEITOS:
 *   - O status NUNCA traz o token nem o hash: só se há um configurado (Spec 12 RN-03).
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/McpController.php,
 *   backend/app/Http/Resources/LacunaMcpResource.php.
 */
import type { Papel } from './usuario'

export interface StatusMcp {
  /** Ligado = há usuário ativo em MCP_USUARIO_EMAIL e um token configurado. */
  ativo: boolean
  /** Em nome de quem o MCP age (null se MCP_USUARIO_EMAIL está vazio ou o usuário não vale). */
  usuario: { id: number; name: string; papel: Papel } | null
  token_configurado: boolean
  /** Endereço para colar no cliente MCP, ex.: http://localhost:8000/mcp. */
  url: string
}

/** Uma pergunta que o modelo não conseguiu responder com as tools (já mascarada no backend). */
export interface LacunaMcp {
  id: number
  pergunta: string
  contexto: string | null
  usuario?: { id: number; name: string }
  /** ISO 8601 com fuso. */
  criado_em: string
}

export interface FiltrosLacunas {
  de?: string
  ate?: string
  page?: number
}
