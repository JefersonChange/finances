/**
 * O QUE É: chamadas HTTP de funcionários (Spec 02).
 * POR QUE EXISTE: [Spec 13 RN-03] uma função tipada por operação; só services/api fala HTTP.
 * QUEM USA: views/funcionarios, RateioEditor (lista de funcionários ativos), filtros.
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/FuncionarioController.php.
 */
import type { Paginado, RespostaResource } from '@/types/api'
import type { FiltrosFuncionarios, Funcionario, ItemLinhaDoTempo } from '@/types/funcionario'
import type { DadosFuncionario } from '@/schemas/funcionario'
import { cliente } from './cliente'

export async function listarFuncionarios(
  filtros: FiltrosFuncionarios & { per_page?: number } = {},
): Promise<Paginado<Funcionario>> {
  const { data } = await cliente.get<Paginado<Funcionario>>('/funcionarios', { params: filtros })
  return data
}

export async function buscarFuncionario(id: number): Promise<Funcionario> {
  const { data } = await cliente.get<RespostaResource<Funcionario>>(`/funcionarios/${id}`)
  return data.data
}

export async function criarFuncionario(dados: DadosFuncionario): Promise<Funcionario> {
  const { data } = await cliente.post<RespostaResource<Funcionario>>('/funcionarios', dados)
  return data.data
}

export async function atualizarFuncionario(
  id: number,
  dados: DadosFuncionario,
): Promise<Funcionario> {
  const { data } = await cliente.put<RespostaResource<Funcionario>>(`/funcionarios/${id}`, dados)
  return data.data
}

export async function excluirFuncionario(id: number): Promise<void> {
  await cliente.delete(`/funcionarios/${id}`)
}

export async function buscarLinhaDoTempo(
  id: number,
  periodo: { de?: string; ate?: string } = {},
): Promise<ItemLinhaDoTempo[]> {
  const { data } = await cliente.get<RespostaResource<ItemLinhaDoTempo[]>>(
    `/funcionarios/${id}/linha-do-tempo`,
    { params: periodo },
  )
  return data.data
}
