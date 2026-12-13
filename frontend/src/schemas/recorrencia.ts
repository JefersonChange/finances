/**
 * O QUE É: schema Zod do cadastro de recorrência.
 * POR QUE EXISTE: [Spec 13 RN-08] espelha o SalvarRecorrenciaRequest (Spec 09 RN-01).
 *   [Invariante I5] valor em Centavos no formulário; `paraApiRecorrencia()` converte para texto.
 * QUEM USA: components/recorrencias/RecorrenciaFormModal.vue.
 * VEJA TAMBÉM: backend/app/Http/Requests/Recorrencias/SalvarRecorrenciaRequest.php.
 */
import { z } from 'zod'
import { centavosParaDecimal, type Centavos } from '@/utils/dinheiro'

const DATA_ISO = /^\d{4}-\d{2}-\d{2}$/

export const schemaRecorrencia = z
  .object({
    funcionario_id: z.number({
      required_error: 'Escolha o funcionário.',
      invalid_type_error: 'Escolha o funcionário.',
    }),
    tipo_id: z.number({ required_error: 'Escolha o tipo.', invalid_type_error: 'Escolha o tipo.' }),
    descricao: z.string().max(255, 'A descrição pode ter no máximo 255 caracteres.').nullable(),
    valor: z
      .number({ required_error: 'Informe o valor.', invalid_type_error: 'Informe o valor.' })
      .int()
      .positive('O valor precisa ser maior que zero.'),
    dia_do_mes: z
      .number({ required_error: 'Informe o dia.', invalid_type_error: 'Informe o dia.' })
      .int('Use um dia inteiro.')
      .min(1, 'O dia vai de 1 a 31.')
      .max(31, 'O dia vai de 1 a 31 (31 em fevereiro vira o último dia do mês).'),
    inicio: z.string({ required_error: 'Informe o início.' }).regex(DATA_ISO, 'Informe o início.'),
    fim: z.string().regex(DATA_ISO, 'Data inválida.').nullable(),
    ativo: z.boolean(),
  })
  .refine((d) => d.fim === null || d.fim >= d.inicio, {
    path: ['fim'],
    message: 'O fim não pode ser antes do início.',
  })

export type DadosRecorrenciaForm = z.infer<typeof schemaRecorrencia>

export type DadosRecorrenciaApi = Omit<DadosRecorrenciaForm, 'valor'> & { valor: string }

export function paraApiRecorrencia(dados: DadosRecorrenciaForm): DadosRecorrenciaApi {
  return { ...dados, valor: centavosParaDecimal(dados.valor as Centavos) }
}
