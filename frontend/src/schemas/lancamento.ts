/**
 * O QUE É: schemas Zod do lançamento (formulário) e do motivo (rejeitar/desaprovar).
 * POR QUE EXISTE: [Spec 13 RN-08] espelham o SalvarLancamentoRequest e o MotivoRequest.
 *   [Invariante I5] No formulário o valor é CENTAVOS INTEIROS (vem do MoneyInput); na hora de
 *   enviar, `paraApi()` converte para o texto decimal que a API exige ("123.45"), nunca number.
 *   [Invariante I3] `item_id` é obrigatório: todo lançamento pertence a exatamente um item.
 * QUEM USA: LancamentoFormView, ModalMotivo, services/api/lancamentos.ts.
 * VEJA TAMBÉM: backend/app/Http/Requests/Lancamentos/SalvarLancamentoRequest.php, MotivoRequest.php.
 */
import { z } from 'zod'
import { centavosParaDecimal, type Centavos } from '@/utils/dinheiro'

const DATA_ISO = /^\d{4}-\d{2}-\d{2}$/
/** Maior valor aceito pelo banco: NUMERIC(14,2) → 999.999.999.999,99. */
const MAXIMO_CENTAVOS = 99_999_999_999_999

export const schemaLancamento = z.object({
  item_id: z.number({ required_error: 'Escolha o item.', invalid_type_error: 'Escolha o item.' }),
  tipo_id: z.number({ required_error: 'Escolha o tipo.', invalid_type_error: 'Escolha o tipo.' }),
  descricao: z
    .string({ required_error: 'Informe a descrição.' })
    .trim()
    .min(1, 'Informe a descrição.')
    .max(255, 'A descrição pode ter no máximo 255 caracteres.'),
  valor: z
    .number({ required_error: 'Informe o valor.', invalid_type_error: 'Informe o valor.' })
    .int()
    .positive('O valor precisa ser maior que zero.')
    .max(MAXIMO_CENTAVOS, 'Valor alto demais.'),
  data_competencia: z
    .string({ required_error: 'Informe a competência.' })
    .regex(DATA_ISO, 'Informe a data de competência.'),
  data_pagamento: z.string().regex(DATA_ISO, 'Data inválida.').nullable(),
  observacao: z.string().max(5000, 'Use no máximo 5000 caracteres.').nullable(),
})

export type DadosLancamentoForm = z.infer<typeof schemaLancamento>

/** O que a API recebe: valor como TEXTO decimal (Invariante I5). */
export type DadosLancamentoApi = Omit<DadosLancamentoForm, 'valor'> & {
  valor: string
  idempotency_key?: string
  documento_ids?: number[]
}

export function paraApi(
  dados: DadosLancamentoForm,
  idempotencyKey?: string,
  documentoIds?: number[],
): DadosLancamentoApi {
  return {
    ...dados,
    valor: centavosParaDecimal(dados.valor as Centavos),
    observacao: dados.observacao === '' ? null : dados.observacao,
    data_pagamento: dados.data_pagamento === '' ? null : dados.data_pagamento,
    ...(idempotencyKey ? { idempotency_key: idempotencyKey } : {}),
    ...(documentoIds && documentoIds.length > 0 ? { documento_ids: documentoIds } : {}),
  }
}

export const schemaMotivo = z.object({
  motivo: z
    .string({ required_error: 'Informe o motivo.' })
    .trim()
    .min(3, 'O motivo precisa ter pelo menos 3 caracteres.')
    .max(500, 'O motivo pode ter no máximo 500 caracteres.'),
})
