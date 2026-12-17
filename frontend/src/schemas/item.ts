/**
 * O QUE É: schema Zod do formulário de item.
 * POR QUE EXISTE: [Spec 13 RN-08] espelha o SalvarItemRequest do Laravel (mesmos campos e
 *   limites). O teste schemas/__tests__/espelhoBackend.spec.ts compara este schema com as regras
 *   exportadas do backend: se um mudar sem o outro, o teste quebra.
 * QUEM USA: ItemFormView (VeeValidate) e services/api/itens.ts (tipo DadosItem).
 * VEJA TAMBÉM: backend/app/Http/Requests/Itens/SalvarItemRequest.php, docs/specs/02-itens.md,
 *   docs/specs/16-grupos.md (grupo_id opcional).
 */
import { z } from 'zod'

export const schemaItem = z.object({
  nome: z
    .string({ required_error: 'Informe o nome.' })
    .trim()
    .min(3, 'O nome precisa ter pelo menos 3 caracteres.')
    .max(150, 'O nome pode ter no máximo 150 caracteres.'),
  descricao: z.string().trim().max(500, 'Use no máximo 500 caracteres.').nullable(),
  ativo: z.boolean(),
  grupo_id: z.number().int().nullable(),
})

export type DadosItem = z.infer<typeof schemaItem>
