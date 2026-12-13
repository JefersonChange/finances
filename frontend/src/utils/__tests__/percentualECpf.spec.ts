/**
 * PROVA: [Spec 04 RN-08] percentuais em centésimos inteiros; "Dividir igualmente" soma 100;
 *   validação de CPF igual à do backend.
 */
import { describe, expect, it } from 'vitest'
import { dividirIgualmente, percentualParaCentesimos } from '../percentual'
import { mascararCpfAoDigitar, validarCpf } from '../cpf'

describe('utils/percentual', () => {
  it('converte texto em centésimos', () => {
    expect(percentualParaCentesimos('33.33')).toBe(3333)
    expect(percentualParaCentesimos('33,3')).toBe(3330)
    expect(percentualParaCentesimos('100')).toBe(10000)
    expect(percentualParaCentesimos('1.234')).toBeNull()
  })

  it('dividir igualmente soma exatamente 100 e põe a sobra na primeira linha', () => {
    const partes = dividirIgualmente(3)
    expect(partes).toEqual(['33.34', '33.33', '33.33'])
    expect(partes.reduce((s, p) => s + (percentualParaCentesimos(p) ?? 0), 0)).toBe(10000)
    expect(dividirIgualmente(7).reduce((s, p) => s + (percentualParaCentesimos(p) ?? 0), 0)).toBe(
      10000,
    )
  })
})

describe('utils/cpf', () => {
  it('valida os dígitos verificadores (CPF fictício gerado com DV válido)', () => {
    expect(validarCpf('284.731.906-96')).toBe(true)
    expect(validarCpf('284.731.906-95')).toBe(false)
    expect(validarCpf('111.111.111-11')).toBe(false)
  })

  it('aplica a máscara ao digitar', () => {
    expect(mascararCpfAoDigitar('28473190696')).toBe('284.731.906-96')
    expect(mascararCpfAoDigitar('2847')).toBe('284.7')
  })
})
