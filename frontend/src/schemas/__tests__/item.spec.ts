/**
 * PROVA: [Spec 02 RN-01] o schema do item recusa nome curto ou longo demais e aceita descrição
 *   vazia (null), com as mensagens em português que a tela mostra.
 */
import { describe, expect, it } from 'vitest'
import { schemaItem } from '../item'

describe('schemaItem', () => {
  it('aceita um item válido e tira espaços das pontas do nome', () => {
    const resultado = schemaItem.parse({
      nome: '  Cartão de crédito ',
      descricao: null,
      ativo: true,
      grupo_id: null,
    })
    expect(resultado.nome).toBe('Cartão de crédito')
    expect(resultado.grupo_id).toBeNull()
  })

  it('recusa nome com menos de 3 ou mais de 150 caracteres', () => {
    const curto = schemaItem.safeParse({ nome: 'ab', descricao: null, ativo: true, grupo_id: null })
    const longo = schemaItem.safeParse({
      nome: 'x'.repeat(151),
      descricao: null,
      ativo: true,
      grupo_id: null,
    })

    expect(curto.success).toBe(false)
    expect(curto.error?.issues[0]?.message).toBe('O nome precisa ter pelo menos 3 caracteres.')
    expect(longo.success).toBe(false)
  })

  it('recusa descrição com mais de 500 caracteres', () => {
    const r = schemaItem.safeParse({
      nome: 'Carro',
      descricao: 'x'.repeat(501),
      ativo: true,
      grupo_id: null,
    })
    expect(r.success).toBe(false)
  })
})
