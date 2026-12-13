/**
 * O QUE É: chamadas HTTP de autenticação (login, logout, "quem sou eu").
 * POR QUE EXISTE: [Spec 13 RN-03] uma função tipada por operação da API; o resto do front
 *   nunca monta URL nem lida com o formato `{ data: ... }` dos Resources do Laravel.
 * QUEM USA: stores/auth.ts.
 * VEJA TAMBÉM: backend/routes/api.php, backend/app/Http/Controllers/Api/V1/AuthController.php.
 */
import type { Usuario } from '@/types/usuario'
import type { DadosLogin } from '@/schemas/login'
import { buscarCookieCsrf, cliente } from './cliente'

/** Os API Resources do Laravel embrulham o objeto em `data`. */
interface RespostaResource<T> {
  data: T
}

export async function entrar(dados: DadosLogin): Promise<Usuario> {
  await buscarCookieCsrf()
  const { data } = await cliente.post<RespostaResource<Usuario>>('/login', dados)
  return data.data
}

export async function sair(): Promise<void> {
  await cliente.post('/logout')
}

export async function buscarUsuarioAtual(): Promise<Usuario> {
  const { data } = await cliente.get<RespostaResource<Usuario>>('/me')
  return data.data
}
