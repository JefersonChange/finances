/**
 * O QUE É: chamadas HTTP de itens (Spec 02).
 * POR QUE EXISTE: [Spec 13 RN-03] uma função tipada por operação; só services/api fala HTTP.
 * QUEM USA: views/itens, relatórios (filtro e seletor de item).
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/ItemController.php.
 */
import type { Paginado, RespostaResource } from '@/types/api'
import type { EntradaLinhaDoTempo, FiltrosItens, Item } from '@/types/item'
import type { DadosItem } from '@/schemas/item'
import { cliente } from './cliente'

export async function listarItens(
  filtros: FiltrosItens & { per_page?: number } = {},
): Promise<Paginado<Item>> {
  const { data } = await cliente.get<Paginado<Item>>('/itens', { params: filtros })
  return data
}

export async function buscarItem(id: number): Promise<Item> {
  const { data } = await cliente.get<RespostaResource<Item>>(`/itens/${id}`)
  return data.data
}

export async function criarItem(dados: DadosItem): Promise<Item> {
  const { data } = await cliente.post<RespostaResource<Item>>('/itens', dados)
  return data.data
}

export async function atualizarItem(id: number, dados: DadosItem): Promise<Item> {
  const { data } = await cliente.put<RespostaResource<Item>>(`/itens/${id}`, dados)
  return data.data
}

export async function excluirItem(id: number): Promise<void> {
  await cliente.delete(`/itens/${id}`, { data: { confirmado: true } })
}

export async function buscarLinhaDoTempo(
  id: number,
  periodo: { de?: string; ate?: string } = {},
): Promise<EntradaLinhaDoTempo[]> {
  const { data } = await cliente.get<RespostaResource<EntradaLinhaDoTempo[]>>(
    `/itens/${id}/linha-do-tempo`,
    { params: periodo },
  )
  return data.data
}
