/**
 * O QUE É: tipos do usuário logado, espelhando o UsuarioResource do Laravel.
 * POR QUE EXISTE: o TypeScript avisa na hora de compilar se o front usar um campo que a API não manda.
 * QUEM USA: services/api/auth.ts, stores/auth.ts, router (guard de papéis).
 * VEJA TAMBÉM: backend/app/Http/Resources/UsuarioResource.php, backend/app/Enums/PapelUsuario.php.
 */

/** Os três papéis da Spec 01. Os valores são idênticos aos do Enum PapelUsuario do backend. */
export type Papel = 'admin' | 'revisor' | 'consulta'

export interface Usuario {
  id: number
  name: string
  email: string
  papel: Papel
}
