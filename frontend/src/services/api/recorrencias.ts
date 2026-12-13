/**
 * O QUE É: chamadas HTTP do cadastro de recorrências (Spec 09).
 * POR QUE EXISTE: [Spec 13 RN-03]. A aprovação em lote fica em services/api/lancamentos.ts
 *   (`aprovarLote`), porque a rota é de lançamentos.
 * QUEM USA: RecorrenciasView, RecorrenciaFormModal.
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/RecorrenciaController.php.
 */
import type { RespostaResource } from '@/types/api'
import type { Recorrencia } from '@/types/relatorio'
import type { DadosRecorrenciaApi } from '@/schemas/recorrencia'
import { cliente } from './cliente'

export async function listarRecorrencias(): Promise<Recorrencia[]> {
  const { data } = await cliente.get<RespostaResource<Recorrencia[]>>('/recorrencias')
  return data.data
}

export async function criarRecorrencia(dados: DadosRecorrenciaApi): Promise<Recorrencia> {
  const { data } = await cliente.post<RespostaResource<Recorrencia>>('/recorrencias', dados)
  return data.data
}

export async function atualizarRecorrencia(
  id: number,
  dados: DadosRecorrenciaApi,
): Promise<Recorrencia> {
  const { data } = await cliente.patch<RespostaResource<Recorrencia>>(`/recorrencias/${id}`, dados)
  return data.data
}

/** 409 quando a recorrência já gerou lançamentos (desative em vez de excluir). */
export async function excluirRecorrencia(id: number): Promise<void> {
  await cliente.delete(`/recorrencias/${id}`)
}
