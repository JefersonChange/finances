/**
 * O QUE É: schema Zod do formulário de grupo (nome e cor).
 * POR QUE EXISTE: [Spec 13 RN-08] espelha o SalvarGrupoRequest do Laravel.
 * QUEM USA: GruposView (VeeValidate) e services/api/grupos.ts.
 * VEJA TAMBÉM: backend/app/Http/Requests/Grupos/SalvarGrupoRequest.php, docs/specs/16-grupos.md.
 */
import { z } from 'zod'

export const schemaGrupo = z.object({
  nome: z
    .string({ required_error: 'Informe o nome.' })
    .trim()
    .min(3, 'O nome precisa ter pelo menos 3 caracteres.')
    .max(80, 'O nome pode ter no máximo 80 caracteres.'),
  cor: z
    .string({ required_error: 'Escolha uma cor.' })
    .regex(/^#[0-9A-Fa-f]{6}$/, 'Use uma cor hexadecimal, como #1D4ED8.'),
})

export type DadosGrupo = z.infer<typeof schemaGrupo>
