/**
 * O QUE É: percentuais do rateio como inteiros em centésimos de ponto (33,33% = 3333).
 * POR QUE EXISTE: [Invariante I5] [Spec 04 RN-08] "o rateio soma 100" precisa ser uma conta
 *   exata. 33.33 + 33.33 + 33.34 em float pode não dar 100; 3333 + 3333 + 3334 dá 10000 sempre.
 * QUEM USA: RateioEditor, schema do lançamento.
 * VEJA TAMBÉM: backend/app/Support/Percentual.php (mesma regra no PHP).
 */

export const CEM_POR_CENTO = 10000
/** Mesmo formato do backend (Percentual::REGEX). */
export const REGEX_PERCENTUAL = /^\d{1,3}(\.\d{1,2})?$/

/** "33.3" → 3330. Aceita vírgula também ("33,3"). Inválido → null. */
export function percentualParaCentesimos(texto: string): number | null {
  const normalizado = texto.trim().replace(',', '.')
  if (!REGEX_PERCENTUAL.test(normalizado)) {
    return null
  }
  const [inteiros = '0', fracao = ''] = normalizado.split('.')
  return Number(inteiros) * 100 + Number(fracao.padEnd(2, '0'))
}

/** 3330 → "33.30" (formato que a API espera). */
export function centesimosParaPercentual(centesimos: number): string {
  return `${Math.trunc(centesimos / 100)}.${String(centesimos % 100).padStart(2, '0')}`
}

/**
 * Divide 100% igualmente entre `quantidade` linhas: a sobra de centésimos vai para a primeira
 * (Spec 04 seção 8, "Dividir igualmente"). 3 linhas → ["33.34", "33.33", "33.33"].
 */
export function dividirIgualmente(quantidade: number): string[] {
  if (quantidade <= 0) {
    return []
  }
  const base = Math.trunc(CEM_POR_CENTO / quantidade)
  const sobra = CEM_POR_CENTO - base * quantidade
  return Array.from({ length: quantidade }, (_, i) =>
    centesimosParaPercentual(i === 0 ? base + sobra : base),
  )
}
