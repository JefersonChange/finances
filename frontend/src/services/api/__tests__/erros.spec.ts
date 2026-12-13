/**
 * PROVA: [Spec 13 RN-07] erros 422 do Laravel viram erros de campo, inclusive aninhados.
 */
import { describe, expect, it } from 'vitest'
import { erroHttp } from './erroHttp'
import {
  aplicarErros422,
  caminhoLaravelParaVeeValidate,
  extrairErros422,
  statusHttp,
} from '../erros'

describe('caminhoLaravelParaVeeValidate', () => {
  it.each([
    ['email', 'email'],
    ['rateios.0.percentual', 'rateios[0].percentual'],
    ['itens.12', 'itens[12]'],
    ['a.b', 'a.b'],
  ])('converte %s em %s', (entrada, saida) => {
    expect(caminhoLaravelParaVeeValidate(entrada)).toBe(saida)
  })
})

describe('extrairErros422', () => {
  it('RN-07: pega a primeira mensagem de cada campo de um 422', () => {
    const erro = erroHttp(422, {
      message: 'dados inválidos',
      errors: {
        email: ['E-mail ou senha incorretos.', 'outra'],
        'rateios.1.percentual': ['Soma ≠ 100'],
      },
    })

    expect(extrairErros422(erro)).toEqual({
      email: 'E-mail ou senha incorretos.',
      'rateios[1].percentual': 'Soma ≠ 100',
    })
  })

  it('devolve null para erros que não são 422', () => {
    expect(extrairErros422(erroHttp(500, {}))).toBeNull()
    expect(extrairErros422(new Error('rede'))).toBeNull()
  })
})

describe('statusHttp', () => {
  it('lê o status de erros da API e devolve undefined para os outros', () => {
    expect(statusHttp(erroHttp(429, {}))).toBe(429)
    expect(statusHttp(new Error('x'))).toBeUndefined()
  })
})

describe('aplicarErros422 (Spec 13 RN-07)', () => {
  it('aplica os erros nos campos e devolve true; outro erro devolve false', () => {
    const recebidos: Record<string, string>[] = []
    const ok = aplicarErros422(
      (e) => recebidos.push(e),
      erroHttp(422, { errors: { 'rateios.1.percentual': ['Inválido.'] } }),
    )
    expect(ok).toBe(true)
    expect(recebidos[0]).toEqual({ 'rateios[1].percentual': 'Inválido.' })
    expect(aplicarErros422(() => undefined, erroHttp(500, {}))).toBe(false)
  })
})
