/**
 * O QUE É: schemas Zod do formulário da revisão de documento (Spec 08 seção 7).
 * POR QUE EXISTE: [Spec 13 RN-08] espelham o AprovarDocumentoRequest do Laravel (o teste
 *   espelhoBackend.spec.ts compara). O front valida antes de enviar; o backend confere de novo e
 *   aplica as regras de negócio (rateio = 100, mês fechado, soma ≤ total).
 * QUEM USA: views/documentos/RevisaoView.vue.
 * CONCEITOS:
 *   - [Invariante I5] Valores no formulário são Centavos (inteiros); `paraApiAprovacao()` converte
 *     para o texto decimal que a API recebe.
 *   - `itens_indices`: quais itens da nota cada lançamento cobre (modos "por item" e "agrupado").
 * VEJA TAMBÉM: backend/app/Http/Requests/Documentos/AprovarDocumentoRequest.php.
 */
import { z } from 'zod'
import { centavosParaDecimal, type Centavos } from '@/utils/dinheiro'
import { schemaLinhaRateio, schemaMotivo } from './lancamento'

const DATA_ISO = /^\d{4}-\d{2}-\d{2}$/
const MAXIMO_CENTAVOS = 99_999_999_999_999

const centavos = (obrigatorio: string) =>
  z
    .number({ required_error: obrigatorio, invalid_type_error: obrigatorio })
    .int()
    .positive('O valor precisa ser maior que zero.')
    .max(MAXIMO_CENTAVOS, 'Valor alto demais.')

/** Um lançamento montado na revisão (espelha `lancamentos.*` do backend). */
export const schemaLancamentoRevisao = z.object({
  tipo_id: z.number({ required_error: 'Escolha o tipo.', invalid_type_error: 'Escolha o tipo.' }),
  descricao: z
    .string({ required_error: 'Informe a descrição.' })
    .trim()
    .min(1, 'Informe a descrição.')
    .max(255, 'A descrição pode ter no máximo 255 caracteres.'),
  valor: centavos('Informe o valor.'),
  data_competencia: z
    .string({ required_error: 'Informe a competência.' })
    .regex(DATA_ISO, 'Informe a data de competência.'),
  itens_indices: z.array(z.number().int().min(0)),
  rateios: z.array(schemaLinhaRateio),
})

/** Item da nota que não vira lançamento (espelha `ignorados.*`). */
export const schemaItemIgnorado = z.object({
  indice: z.number().int().min(0),
  motivo: z
    .string({ required_error: 'Explique por que o item foi ignorado.' })
    .trim()
    .min(3, 'Explique em pelo menos 3 caracteres por que o item foi ignorado.')
    .max(200, 'Use no máximo 200 caracteres.'),
})

export const schemaAprovacao = z.object({
  /** Cabeçalho conferido. valor_total em centavos; os demais como texto. */
  campos: z.object({
    valor_total: centavos('Informe o valor total da nota.'),
    emitente_cnpj: z.string().max(255).nullable(),
    emitente_nome: z.string().max(255).nullable(),
    data_emissao: z.string().max(255).nullable(),
    numero: z.string().max(255).nullable(),
  }),
  lancamentos: z.array(schemaLancamentoRevisao).min(1, 'Inclua pelo menos um lançamento.').max(200),
  ignorados: z.array(schemaItemIgnorado),
})

export type DadosAprovacaoForm = z.infer<typeof schemaAprovacao>
export type LancamentoRevisaoForm = z.infer<typeof schemaLancamentoRevisao>

/** O que a API recebe: dinheiro como TEXTO decimal (I5). */
export interface DadosAprovacaoApi {
  version: number
  campos: Record<string, string | null>
  lancamentos: (Omit<LancamentoRevisaoForm, 'valor'> & { valor: string })[]
  ignorados: DadosAprovacaoForm['ignorados']
}

export function paraApiAprovacao(dados: DadosAprovacaoForm, version: number): DadosAprovacaoApi {
  return {
    version,
    campos: {
      ...dados.campos,
      valor_total: centavosParaDecimal(dados.campos.valor_total as Centavos),
    },
    lancamentos: dados.lancamentos.map((l) => ({
      ...l,
      valor: centavosParaDecimal(l.valor as Centavos),
    })),
    ignorados: dados.ignorados,
  }
}

/** Rejeitar usa o mesmo motivo (3 a 500) dos lançamentos. */
export const schemaRejeicao = schemaMotivo
