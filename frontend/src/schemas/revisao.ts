/**
 * O QUE É: schemas Zod da conferência do anexo (Spec 08 seção 7, ADR 11).
 * POR QUE EXISTE: [Spec 13 RN-08] espelham o AprovarDocumentoRequest. Sem tipo nem lançamentos.
 * QUEM USA: views/documentos/RevisaoView.vue.
 * VEJA TAMBÉM: backend/app/Http/Requests/Documentos/AprovarDocumentoRequest.php.
 */
import { z } from 'zod'
import { centavosParaDecimal, type Centavos } from '@/utils/dinheiro'
import { schemaMotivo } from './lancamento'

const MAXIMO_CENTAVOS = 99_999_999_999_999

const centavos = (obrigatorio: string) =>
  z
    .number({ required_error: obrigatorio, invalid_type_error: obrigatorio })
    .int()
    .positive('O valor precisa ser maior que zero.')
    .max(MAXIMO_CENTAVOS, 'Valor alto demais.')

export const schemaAprovacao = z.object({
  campos: z.object({
    valor_total: centavos('Informe o valor total da nota.'),
    emitente_cnpj: z.string().max(255).nullable(),
    emitente_nome: z.string().max(255).nullable(),
    data_emissao: z.string().max(255).nullable(),
    numero: z.string().max(255).nullable(),
  }),
})

export type DadosAprovacaoForm = z.infer<typeof schemaAprovacao>

export interface DadosAprovacaoApi {
  version: number
  campos: Record<string, string | null>
}

export function paraApiAprovacao(dados: DadosAprovacaoForm, version: number): DadosAprovacaoApi {
  return {
    version,
    campos: {
      ...dados.campos,
      valor_total: centavosParaDecimal(dados.campos.valor_total as Centavos),
    },
  }
}

export const schemaRejeicao = schemaMotivo
