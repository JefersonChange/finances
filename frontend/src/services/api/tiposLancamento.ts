/**
 * O QUE É: chamadas HTTP de tipos de lançamento (Spec 03).
 * POR QUE EXISTE: [Spec 13 RN-03] uma função tipada por operação.
 * QUEM USA: stores/tipos.ts (cache). As telas leem do store, não daqui.
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/TipoLancamentoController.php.
 */
import type { RespostaResource } from '@/types/api'
import type { Direcao, TipoLancamento } from '@/types/lancamento'
import type { DadosTipoLancamento } from '@/schemas/tipoLancamento'
import { cliente } from './cliente'

export async function listarTipos(filtros: { direcao?: Direcao } = {}): Promise<TipoLancamento[]> {
  const { data } = await cliente.get<RespostaResource<TipoLancamento[]>>('/tipos-lancamento', {
    params: filtros,
  })
  return data.data
}

export async function criarTipo(dados: DadosTipoLancamento): Promise<TipoLancamento> {
  const { data } = await cliente.post<RespostaResource<TipoLancamento>>('/tipos-lancamento', dados)
  return data.data
}

export async function atualizarTipo(
  id: number,
  dados: DadosTipoLancamento,
): Promise<TipoLancamento> {
  const { data } = await cliente.put<RespostaResource<TipoLancamento>>(
    `/tipos-lancamento/${id}`,
    dados,
  )
  return data.data
}

export async function excluirTipo(id: number): Promise<void> {
  await cliente.delete(`/tipos-lancamento/${id}`)
}
