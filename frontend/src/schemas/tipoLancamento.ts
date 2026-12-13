/**
 * O QUE É: schema Zod do formulário de tipo de lançamento.
 * POR QUE EXISTE: [Spec 13 RN-08] espelha o SalvarTipoLancamentoRequest do Laravel.
 * QUEM USA: TiposView (modal) e services/api/tiposLancamento.ts.
 * VEJA TAMBÉM: backend/app/Http/Requests/TiposLancamento/SalvarTipoLancamentoRequest.php.
 */
import { z } from 'zod'

export const schemaTipoLancamento = z.object({
  nome: z
    .string({ required_error: 'Informe o nome.' })
    .trim()
    .min(2, 'O nome precisa ter pelo menos 2 caracteres.')
    .max(80, 'O nome pode ter no máximo 80 caracteres.'),
  direcao: z.enum(['CUSTO', 'RETORNO']),
  descricao: z.string().trim().max(500, 'Use no máximo 500 caracteres.').nullable(),
  ativo: z.boolean(),
})

export type DadosTipoLancamento = z.infer<typeof schemaTipoLancamento>
