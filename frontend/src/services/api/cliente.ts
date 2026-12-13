/**
 * O QUE É: a única instância do Axios do projeto e o tratamento global de erros HTTP.
 * POR QUE EXISTE: [Spec 13 RN-03/RN-05/RN-06] só esta pasta fala HTTP. Centralizar aqui
 *   garante que toda chamada leva o cookie de sessão e o token CSRF, e que 401/419 são tratados
 *   do mesmo jeito em todas as telas.
 * QUEM USA: os outros arquivos de services/api/ (auth.ts...). Nenhum componente importa daqui.
 * CONCEITOS:
 *   - withCredentials: envia o cookie de sessão (HttpOnly) que o Laravel criou no login.
 *   - withXSRFToken: copia o cookie XSRF-TOKEN para o cabeçalho X-XSRF-TOKEN (proteção CSRF).
 *   - Interceptor: função que o Axios chama em toda resposta, antes de quem fez a chamada.
 * VEJA TAMBÉM: docs/adr/0008-spa-sanctum-cookie.md, src/main.ts (onde os callbacks são ligados).
 */
import axios, { AxiosError, type InternalAxiosRequestConfig } from 'axios'

export const cliente = axios.create({
  // Relativo: no dev, o Vite repassa /api para o Laravel (proxy em vite.config.ts).
  baseURL: '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

/** Busca o cookie XSRF-TOKEN. Precisa acontecer antes do login (Spec 01 RN-02). */
export async function buscarCookieCsrf(): Promise<void> {
  // Fica fora de /api/v1: é uma rota registrada pelo próprio Sanctum.
  await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
}

/**
 * [Decisão] O cliente HTTP não importa o store de auth nem o router (evita dependência circular
 * e mantém a regra de camadas da Spec 13). Quem sabe o que fazer num 401 registra um callback aqui.
 */
let aoPerderSessao: (() => void) | null = null

export function registrarAoPerderSessao(callback: () => void): void {
  aoPerderSessao = callback
}

/**
 * [Spec 13 RN-06] Erros que toda tela trata igual: 403 (sem permissão), 5xx e rede fora.
 * Quem mostra a mensagem (o store de notificações) registra o callback no main.ts.
 */
export type ErroGlobal = 'sem-permissao' | 'servidor' | 'rede'
let aoErroGlobal: ((tipo: ErroGlobal) => void) | null = null

export function registrarAoErroGlobal(callback: (tipo: ErroGlobal) => void): void {
  aoErroGlobal = callback
}

/** Marca na própria requisição que ela já foi repetida, para nunca entrar em laço. */
interface ConfigComRepeticao extends InternalAxiosRequestConfig {
  _repetidaAposCsrf?: boolean
}

cliente.interceptors.response.use(
  (resposta) => resposta,
  async (erro: unknown) => {
    if (erro instanceof AxiosError && !erro.response && erro.code !== AxiosError.ERR_CANCELED) {
      // Sem resposta: servidor fora do ar ou rede caiu.
      aoErroGlobal?.('rede')
    }
    if (!(erro instanceof AxiosError) || !erro.response || !erro.config) {
      return Promise.reject(erro)
    }

    const status = erro.response.status
    const config: ConfigComRepeticao = erro.config

    // [Spec 13 RN-06] 419 = token CSRF expirado. Buscamos um novo e repetimos UMA vez.
    if (status === 419 && !config._repetidaAposCsrf) {
      config._repetidaAposCsrf = true
      await buscarCookieCsrf()
      return cliente.request(config)
    }

    // [Spec 13 RN-06] 401 = sessão acabou (expirou, logout em outra aba, usuário desativado).
    if (status === 401) {
      aoPerderSessao?.()
    }

    if (status === 403) {
      aoErroGlobal?.('sem-permissao')
    } else if (status >= 500) {
      aoErroGlobal?.('servidor')
    }

    // Todos os erros voltam para quem chamou: 409 e 422 cada tela trata do seu jeito.
    return Promise.reject(erro)
  },
)
