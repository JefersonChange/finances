/**
 * PROVA: [Spec 13 RN-10] exibição por Intl pt-BR e datas DATE sem pular um dia por causa do fuso.
 */
import { describe, expect, it } from 'vitest'
import {
  formatarCompetencia,
  formatarData,
  formatarMoeda,
  formatarPercentual,
  formatarRoi,
  somarMeses,
} from '../formatar'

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

describe('utils/formatar: ROI e meses (Spec 10)', () => {
  it('RN-05: ROI null vira "—" e 0.2500 vira 25,0%', () => {
    expect(formatarRoi(null)).toBe('—')
    expect(formatarRoi('0.2500')).toBe('25,0%')
  })

  it('ROI negativo, arredondamento meio para cima e milhar', () => {
    expect(formatarRoi('-1.0000')).toBe('-100,0%')
    expect(formatarRoi('0.2156')).toBe('21,6%')
    expect(formatarRoi('-0.6667')).toBe('-66,7%')
    expect(formatarRoi('12.3400')).toBe('1.234,0%')
  })

  it('soma meses atravessando o ano, sem Date', () => {
    expect(somarMeses('2026-01', -1)).toBe('2025-12')
    expect(somarMeses('2026-11', 3)).toBe('2027-02')
    expect(formatarCompetencia('2026-03')).toBe('março de 2026')
  })
})
