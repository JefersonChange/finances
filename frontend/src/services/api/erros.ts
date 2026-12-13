/**
 * O QUE É: leitura dos erros HTTP da API: o status de um erro e os erros de campo de um 422.
 * POR QUE EXISTE: [Spec 13 RN-07] um único utilitário para todas as telas. O Laravel devolve
 *   `{ errors: { "itens.0.valor_total": ["..."] } }`; o VeeValidate espera `itens[0].valor_total`.
 *   Fica em services/api porque só esta pasta conhece o Axios (Spec 13 RN-03): stores e views
 *   perguntam "qual o status?" sem importar o Axios.
 * QUEM USA: views com formulário (LoginView e, a partir da F2, todas as outras) e stores.
 * VEJA TAMBÉM: src/services/api/__tests__/erros.spec.ts.
 */
import { AxiosError } from 'axios'

/** Formato padrão do corpo de um 422 do Laravel. */
interface CorpoErro422 {
  message?: string
  errors?: Record<string, string[]>
}

/** Status HTTP de um erro vindo da API, ou `undefined` (rede fora, erro de programação...). */
export function statusHttp(erro: unknown): number | undefined {
  return erro instanceof AxiosError ? erro.response?.status : undefined
}

/** "itens.0.valor_total" → "itens[0].valor_total" (notação de caminho do VeeValidate). */
export function caminhoLaravelParaVeeValidate(caminho: string): string {
  return caminho.replace(/\.(\d+)(?=\.|$)/g, '[$1]')
}

/**
 * Se `erro` for um 422 do Laravel, devolve `{ campo: primeiraMensagem }` pronto para `setErrors`.
 * Para qualquer outro erro, devolve `null` (quem chamou trata como erro genérico).
 */
export function extrairErros422(erro: unknown): Record<string, string> | null {
  if (!(erro instanceof AxiosError) || erro.response?.status !== 422) {
    return null
  }

  const corpo = erro.response.data as CorpoErro422 | undefined
  const resultado: Record<string, string> = {}

  for (const [caminho, mensagens] of Object.entries(corpo?.errors ?? {})) {
    const primeira = mensagens[0]
    if (primeira !== undefined) {
      resultado[caminhoLaravelParaVeeValidate(caminho)] = primeira
    }
  }

  return resultado
}

/**
 * [Spec 13 RN-07] Aplica os erros de um 422 nos campos do formulário (VeeValidate `setErrors`).
 * Devolve `true` se era um 422 (já tratado) e `false` para qualquer outro erro.
 * Exemplo: `itens.1.valor_total` vira erro na SEGUNDA linha dos itens da nota (revisão).
 */
export function aplicarErros422(
  setErrors: (erros: Record<string, string>) => void,
  erro: unknown,
): boolean {
  const erros = extrairErros422(erro)
  if (erros === null) {
    return false
  }
  setErrors(erros)
  return true
}

/** Mensagem do corpo de um erro da API (ex.: o texto de um 409), ou o texto padrão. */
export function mensagemDoErro(erro: unknown, padrao: string): string {
  if (erro instanceof AxiosError) {
    const corpo = erro.response?.data as { message?: unknown } | undefined
    if (typeof corpo?.message === 'string' && corpo.message !== '') {
      return corpo.message
    }
  }
  return padrao
}

/**
 * Corpo JSON da resposta de erro (ex.: 409 com `documento_id` ou `version_atual`), ou null.
 * Existe para as views não importarem axios (Spec 13 RN-03).
 */
export function corpoDoErro<T extends object>(erro: unknown): Partial<T> | null {
  if (erro instanceof AxiosError && erro.response?.data && typeof erro.response.data === 'object') {
    return erro.response.data as Partial<T>
  }
  return null
}
