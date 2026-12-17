/**
 * O QUE É: chamadas HTTP de grupos (Spec 16).
 * POR QUE EXISTE: [Spec 13 RN-03] só services/api fala HTTP.
 * QUEM USA: views/grupos/GruposView, views/itens/ItemFormView.
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/GrupoController.php.
 */
import type { RespostaResource } from '@/types/api'
import type { GrupoResumo } from '@/types/item'
import type { DadosGrupo } from '@/schemas/grupo'
import { cliente } from './cliente'

export async function listarGrupos(): Promise<GrupoResumo[]> {
  const { data } = await cliente.get<RespostaResource<GrupoResumo[]>>('/grupos')
  return data.data
}

export async function criarGrupo(dados: DadosGrupo): Promise<GrupoResumo> {
  const { data } = await cliente.post<RespostaResource<GrupoResumo>>('/grupos', dados)
  return data.data
}

export async function atualizarGrupo(id: number, dados: DadosGrupo): Promise<GrupoResumo> {
  const { data } = await cliente.patch<RespostaResource<GrupoResumo>>(`/grupos/${id}`, dados)
  return data.data
}

export async function excluirGrupo(id: number): Promise<void> {
  await cliente.delete(`/grupos/${id}`, { data: { confirmado: true } })
}
