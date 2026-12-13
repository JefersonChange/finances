/**
 * PROVA: [Spec 13 RN-10] exibição por Intl pt-BR e datas DATE sem pular um dia por causa do fuso.
 */
import { describe, expect, it } from 'vitest'
import { formatarData, formatarMoeda, formatarPercentual } from '../formatar'

// O Intl usa espaço não separável entre "R$" e o número; normalizamos para comparar.
const semNbsp = (texto: string) => texto.replace(/ /g, ' ')

describe('utils/formatar', () => {
  it('formata moeda em BRL', () => {
    expect(semNbsp(formatarMoeda('1234.56'))).toBe('R$ 1.234,56')
    expect(semNbsp(formatarMoeda('0.05'))).toBe('R$ 0,05')
  })

  it('formata DATE sem mudar o dia', () => {
    expect(formatarData('2026-03-01')).toBe('01/03/2026')
    expect(formatarData(null)).toBe('—')
  })

  it('formata percentual com vírgula', () => {
    expect(formatarPercentual('33.33')).toBe('33,33%')
  })
})
