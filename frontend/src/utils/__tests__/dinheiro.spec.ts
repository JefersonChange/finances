/**
 * PROVA: [Invariante I5] [Spec 13 RN-09] conversões de dinheiro são exatas (sem float).
 */
import { describe, expect, it } from 'vitest'
import {
  centavos,
  centavosParaDecimal,
  decimalParaCentavos,
  textoBrParaCentavos,
} from '../dinheiro'

describe('utils/dinheiro', () => {
  it('converte o decimal da API em centavos e volta', () => {
    expect(decimalParaCentavos('1234.56')).toBe(123456)
    expect(decimalParaCentavos('0.5')).toBe(50)
    expect(decimalParaCentavos('10')).toBe(1000)
    expect(decimalParaCentavos('-0.01')).toBe(-1)
    expect(centavosParaDecimal(centavos(123456))).toBe('1234.56')
    expect(centavosParaDecimal(centavos(5))).toBe('0.05')
    expect(centavosParaDecimal(centavos(-150))).toBe('-1.50')
  })

  it('RN-09: 0,1 + 0,2 dá exatamente 30 centavos', () => {
    const soma = (textoBrParaCentavos('0,1') ?? 0) + (textoBrParaCentavos('0,2') ?? 0)
    expect(soma).toBe(30)
  })

  it('lê o que a pessoa cola ou digita no formato brasileiro', () => {
    expect(textoBrParaCentavos('R$ 1.234,56')).toBe(123456)
    expect(textoBrParaCentavos('1234,5')).toBe(123450)
    expect(textoBrParaCentavos('10')).toBe(1000)
    expect(textoBrParaCentavos('1,2,3')).toBeNull()
    expect(textoBrParaCentavos('abc')).toBeNull()
    expect(textoBrParaCentavos('')).toBeNull()
  })

  it('rejeita formato inválido e número não inteiro', () => {
    expect(() => decimalParaCentavos('1,50')).toThrow(RangeError)
    expect(() => decimalParaCentavos('1.234')).toThrow(RangeError)
    expect(() => centavos(1.5)).toThrow(RangeError)
  })
})
