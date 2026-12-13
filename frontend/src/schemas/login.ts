/**
 * O QUE É: schema Zod do formulário de login.
 * POR QUE EXISTE: [Spec 13 RN-08] espelha o LoginRequest do Laravel (mesmos campos, limites
 *   e mensagens). O front avisa na hora; o backend continua sendo quem decide (422).
 *   Mudou um, mude o outro.
 * QUEM USA: views/LoginView.vue (VeeValidate) e services/api/auth.ts (tipo DadosLogin).
 * VEJA TAMBÉM: backend/app/Http/Requests/Auth/LoginRequest.php.
 */
import { z } from 'zod'

export const schemaLogin = z.object({
  email: z
    .string({ required_error: 'Informe o e-mail.' })
    .trim()
    .min(1, 'Informe o e-mail.')
    .email('Informe um e-mail válido.')
    .max(255),
  password: z.string({ required_error: 'Informe a senha.' }).min(1, 'Informe a senha.').max(255),
})

export type DadosLogin = z.infer<typeof schemaLogin>
