/**
 * PROVA: [Spec 13 RN-08] o schema do front tem as mesmas regras e mensagens do LoginRequest.
 */
import { describe, expect, it } from 'vitest'
import { schemaLogin } from '../login'

describe('schemaLogin', () => {
  it('aceita e-mail e senha válidos e remove espaços do e-mail', () => {
    expect(schemaLogin.parse({ email: ' ana@exemplo.test ', password: 'x' })).toEqual({
      email: 'ana@exemplo.test',
      password: 'x',
    })
  })

  it('usa as mesmas mensagens do backend', () => {
    const resultado = schemaLogin.safeParse({ email: 'nao-e-email', password: '' })
    expect(resultado.success).toBe(false)
    const mensagens = resultado.error?.flatten().fieldErrors
    expect(mensagens?.email).toContain('Informe um e-mail válido.')
    expect(mensagens?.password).toContain('Informe a senha.')
  })
})
