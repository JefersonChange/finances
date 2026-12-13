/**
 * O QUE É: conversão de dinheiro entre o texto decimal da API ("1234.56"), centavos inteiros
 *   (123456) e o que a pessoa digita ("R$ 1.234,56").
 * POR QUE EXISTE: [Invariante I5] [Spec 13 RN-09] dinheiro nunca é `float`. 0,1 + 0,2 em float dá
 *   0,30000000000000004; em centavos inteiros dá exatamente 30. Toda conversão fica AQUI, feita
 *   só com texto e inteiros (sem parseFloat nem toFixed, proibidos pelo lint neste arquivo).
 * QUEM USA: MoneyInput, formatar.ts, schemas Zod.
 * CONCEITOS:
 *   - Tipo de marca (branded type): `Centavos` é um number "carimbado"; o TypeScript não deixa
 *     passar um number qualquer onde se espera Centavos sem passar por uma função daqui.
 *   - Number.isSafeInteger: até 9.007.199.254.740.991 centavos (~90 trilhões de reais) o número
 *     inteiro é exato; o banco aceita no máximo NUMERIC(14,2) (12 dígitos antes da vírgula).
 * VEJA TAMBÉM: backend/app/Support/Dinheiro.php (mesma regra no PHP), docs/adr/0005-numeros-via-sql.md.
 */

export type Centavos = number & { readonly __marca: 'Centavos' }

/** Mesmo formato aceito pelo backend (Dinheiro::REGEX_POSITIVO / REGEX_COM_SINAL). */
export const REGEX_DECIMAL_POSITIVO = /^\d{1,12}(\.\d{1,2})?$/
export const REGEX_DECIMAL_COM_SINAL = /^-?\d{1,12}(\.\d{1,2})?$/

export function centavos(valor: number): Centavos {
  if (!Number.isSafeInteger(valor)) {
    throw new RangeError(`Centavos precisam ser inteiros: ${valor}`)
  }
  return valor as Centavos
}

/** "1234.5" → 123450. Só aceita o formato da API (ponto, até 2 casas, sinal opcional). */
export function decimalParaCentavos(decimal: string): Centavos {
  if (!REGEX_DECIMAL_COM_SINAL.test(decimal)) {
    throw new RangeError(`Valor decimal inválido: "${decimal}"`)
  }
  const negativo = decimal.startsWith('-')
  const [inteiros = '0', fracao = ''] = decimal.replace('-', '').split('.')
  // padEnd: "5" vira "50" (cinco décimos = 50 centavos), nunca "05".
  const total = Number(inteiros) * 100 + Number(fracao.padEnd(2, '0'))
  return centavos(negativo && total !== 0 ? -total : total)
}

/** 123450 → "1234.50" (formato que a API espera). */
export function centavosParaDecimal(valor: Centavos): string {
  const negativo = valor < 0
  const absoluto = Math.abs(valor)
  const inteiros = Math.trunc(absoluto / 100)
  const resto = String(absoluto % 100).padStart(2, '0')
  return `${negativo ? '-' : ''}${inteiros}.${resto}`
}

/**
 * Lê o que a pessoa digitou ou colou, no formato brasileiro: "R$ 1.234,56", "1234,5", "10".
 * Devolve `null` se não for um valor válido (ex.: "1,2,3"): o MoneyInput mantém o último valor bom.
 */
export function textoBrParaCentavos(texto: string): Centavos | null {
  const limpo = texto.replace(/R\$/g, '').replace(/\s/g, '')
  if (limpo === '') {
    return null
  }
  // Formato brasileiro: ponto separa milhar (opcional) e vírgula separa centavos.
  const formatoBr = /^-?(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/
  if (!formatoBr.test(limpo)) {
    return null
  }
  const [inteiros = '0', fracao] = limpo.replace(/\./g, '').split(',')
  const decimal = fracao === undefined ? inteiros : `${inteiros}.${fracao}`
  return REGEX_DECIMAL_COM_SINAL.test(decimal) ? decimalParaCentavos(decimal) : null
}
