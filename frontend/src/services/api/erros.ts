/**
 * O QUE É: leitura dos erros HTTP da API: o status de um erro e os erros de campo de um 422.
 * POR QUE EXISTE: [Spec 13 RN-07] um único utilitário para todas as telas. O Laravel devolve
 *   `{ errors: { "rateios.0.percentual": ["..."] } }`; o VeeValidate espera `rateios[0].percentual`.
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

/** "rateios.0.percentual" → "rateios[0].percentual" (notação de caminho do VeeValidate). */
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
