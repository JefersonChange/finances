/**
 * O QUE É: schema Zod do formulário de funcionário.
 * POR QUE EXISTE: [Spec 13 RN-08] espelha o SalvarFuncionarioRequest do Laravel (mesmos campos e
 *   limites). O teste schemas/__tests__/espelhoBackend.spec.ts compara este schema com as regras
 *   exportadas do backend: se um mudar sem o outro, o teste quebra.
 * QUEM USA: FuncionarioFormView (VeeValidate) e services/api/funcionarios.ts (tipo DadosFuncionario).
 * VEJA TAMBÉM: backend/app/Http/Requests/Funcionarios/SalvarFuncionarioRequest.php.
 */
import { z } from 'zod'
import { validarCpf } from '@/utils/cpf'
import { hojeIso } from '@/utils/formatar'

const DATA_ISO = /^\d{4}-\d{2}-\d{2}$/

export const schemaFuncionario = z
  .object({
    nome: z
      .string({ required_error: 'Informe o nome.' })
      .trim()
      .min(3, 'O nome precisa ter pelo menos 3 caracteres.')
      .max(150, 'O nome pode ter no máximo 150 caracteres.'),
    cpf: z
      .string({ required_error: 'Informe o CPF.' })
      .refine(validarCpf, 'Informe um CPF válido.'),
    cargo: z
      .string({ required_error: 'Informe o cargo.' })
      .trim()
      .min(1, 'Informe o cargo.')
      .max(100, 'O cargo pode ter no máximo 100 caracteres.'),
    centro_custo: z.string().trim().max(50, 'Use no máximo 50 caracteres.').nullable(),
    admitido_em: z
      .string({ required_error: 'Informe a data de admissão.' })
      .regex(DATA_ISO, 'Informe a data de admissão.')
      // Comparação de texto "AAAA-MM-DD" funciona porque o formato ordena igual à data.
      .refine((d) => d <= hojeIso(), 'A admissão não pode ser no futuro.'),
    desligado_em: z.string().regex(DATA_ISO, 'Data inválida.').nullable(),
    ativo: z.boolean(),
  })
  .refine((f) => f.desligado_em === null || f.desligado_em >= f.admitido_em, {
    message: 'O desligamento não pode ser antes da admissão.',
    path: ['desligado_em'],
  })

export type DadosFuncionario = z.infer<typeof schemaFuncionario>
