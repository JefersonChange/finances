/**
 * O QUE É: formatação de moeda, data, percentual e CPF para exibir na tela.
 * POR QUE EXISTE: [Spec 13 RN-10] exibição só por `Intl` (pt-BR / BRL), num lugar só, para todas
 *   as telas mostrarem "R$ 1.234,56" e "01/03/2026" do mesmo jeito.
 * QUEM USA: views, componentes de domínio, MoneyInput.
 * CONCEITOS:
 *   - Intl.NumberFormat / Intl.DateTimeFormat: formatação nativa do navegador, por idioma.
 *   - Datas "AAAA-MM-DD" (colunas DATE) NÃO passam por `new Date("2026-03-01")`: isso é lido como
 *     meia-noite UTC e, no fuso de São Paulo (UTC-3), vira 28/02 às 21h. Montamos a data por partes.
 * VEJA TAMBÉM: utils/dinheiro.ts.
 */
import { decimalParaCentavos, type Centavos } from './dinheiro'

const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })
const dataCurta = new Intl.DateTimeFormat('pt-BR', { timeZone: 'UTC' })
const dataHora = new Intl.DateTimeFormat('pt-BR', {
  dateStyle: 'short',
  timeStyle: 'short',
  timeZone: 'America/Sao_Paulo',
})
const mesAno = new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric', timeZone: 'UTC' })

/**
 * Centavos → "R$ 1.234,56". A divisão por 100 aqui só serve para o Intl desenhar o número;
 * o resultado é texto e nunca volta para conta nenhuma.
 */
export function formatarCentavos(valor: Centavos): string {
  return moeda.format(valor / 100)
}

/** "1234.56" (API) → "R$ 1.234,56". */
export function formatarMoeda(decimal: string): string {
  return formatarCentavos(decimalParaCentavos(decimal))
}

/** "2026-03-01" → Date em UTC ao meio-dia (nunca muda de dia, em fuso nenhum). */
function dataIsoParaUtc(iso: string): Date {
  const [ano, mes, dia] = iso.slice(0, 10).split('-').map(Number)
  return new Date(Date.UTC(ano ?? 1970, (mes ?? 1) - 1, dia ?? 1, 12))
}

/** "2026-03-01" → "01/03/2026". */
export function formatarData(iso: string | null | undefined): string {
  return iso ? dataCurta.format(dataIsoParaUtc(iso)) : '—'
}

/** "2026-03-01" → "março de 2026". */
export function formatarMesAno(iso: string): string {
  return mesAno.format(dataIsoParaUtc(iso))
}

/** "2026-03-01T13:00:00-03:00" (timestamptz) → "01/03/2026, 13:00". */
export function formatarDataHora(iso: string | null | undefined): string {
  return iso ? dataHora.format(new Date(iso)) : '—'
}

/** "33.33" → "33,33%". Texto puro: sem conversão para número. */
export function formatarPercentual(decimal: string): string {
  return `${decimal.replace('.', ',')}%`
}

/** Hoje no fuso de São Paulo, no formato "AAAA-MM-DD" (para campos de data). */
export function hojeIso(): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Sao_Paulo' }).format(new Date())
}

const percentualUmaCasa = new Intl.NumberFormat('pt-BR', {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
})

/**
 * [Spec 10 RN-05] ROI "0.2500" (texto, 4 casas) → "25,0%"; null → "—" (sem investimento).
 * A conta é feita em INTEIROS (décimos de milésimo); a divisão final só alimenta o Intl.
 */
export function formatarRoi(roi: string | null): string {
  if (roi === null) return '—'
  const negativo = roi.startsWith('-')
  const [inteira = '0', fracao = ''] = roi.replace('-', '').split('.')
  const dezMilesimos = Number(inteira) * 10000 + Number(fracao.padEnd(4, '0').slice(0, 4))
  // dezMilesimos / 10 = décimos de ponto percentual; arredonda meio para cima.
  const decimosDePercento = Math.round(dezMilesimos / 10) * (negativo ? -1 : 1)
  return `${percentualUmaCasa.format(decimosDePercento / 10)}%`
}

/** "2026-03" → "março de 2026". */
export function formatarCompetencia(mes: string): string {
  return formatarMesAno(`${mes}-01`)
}

/** Mês corrente em São Paulo, "AAAA-MM". */
export function mesAtual(): string {
  return hojeIso().slice(0, 7)
}

/** "2026-03" + (-2) → "2026-01". Só inteiros: sem Date, sem fuso. */
export function somarMeses(mes: string, quantidade: number): string {
  const [ano = 1970, numero = 1] = mes.split('-').map(Number)
  const total = ano * 12 + (numero - 1) + quantidade
  const novoAno = Math.floor(total / 12)
  const novoMes = (total % 12) + 1
  return `${novoAno}-${String(novoMes).padStart(2, '0')}`
}
