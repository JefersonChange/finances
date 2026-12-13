/**
 * O QUE É: fábrica de erros HTTP falsos para os testes.
 * POR QUE AQUI: só services/api conhece o Axios (Spec 13 RN-03); os testes de stores e views
 *   simulam respostas da API por esta função, sem importar o Axios.
 */
import { AxiosError, AxiosHeaders } from 'axios'

export function erroHttp(status: number, data: unknown = {}): AxiosError {
  const config = { headers: new AxiosHeaders() }
  return new AxiosError(`HTTP ${status}`, 'ERR_BAD_RESPONSE', config, null, {
    status,
    statusText: '',
    headers: {},
    config,
    data,
  })
}
