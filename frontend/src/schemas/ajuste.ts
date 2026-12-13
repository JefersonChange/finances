/**
 * O QUE É: schema Zod do formulário de ajuste (lançamento aprovado de mês fechado).
 * POR QUE EXISTE: [Spec 13 RN-08] espelha o AjustarLancamentoRequest. [Spec 04 RN-14] a pessoa
 *   informa o VALOR CORRETO; o backend calcula a diferença e cria o rascunho AJUSTE.
 *   [Invariante I5] no formulário o valor é Centavos (inteiro); `paraApiAjuste()` vira texto.
 * QUEM USA: components/lancamentos/ModalAjuste.vue.
 * VEJA TAMBÉM: backend/app/Http/Requests/Lancamentos/AjustarLancamentoRequest.php.
 */
import { z } from 'zod'
import { centavosParaDecimal, type Centavos } from '@/utils/dinheiro'

export const schemaAjuste = z.object({
  valor_final: z
    .number({
      required_error: 'Informe o valor correto.',
      invalid_type_error: 'Informe o valor correto.',
    })
    .int()
    .positive('O valor correto precisa ser maior que zero.'),
  descricao: z
    .string({ required_error: 'Informe a descrição.' })
    .trim()
    .min(1, 'Informe a descrição.')
    .max(255, 'A descrição pode ter no máximo 255 caracteres.'),
})

export type DadosAjusteForm = z.infer<typeof schemaAjuste>

export interface DadosAjusteApi {
  valor_final: string
  descricao: string
}

export function paraApiAjuste(dados: DadosAjusteForm): DadosAjusteApi {
  return {
    valor_final: centavosParaDecimal(dados.valor_final as Centavos),
    descricao: dados.descricao,
  }
}
