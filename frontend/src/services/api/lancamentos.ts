/**
 * O QUE É: chamadas HTTP de lançamentos e das transições de status (Spec 04).
 * POR QUE EXISTE: [Spec 13 RN-03] uma função tipada por operação.
 *   [Invariante I1] aprovar é uma chamada explícita, feita por um humano clicando num botão.
 * QUEM USA: views/lancamentos.
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/LancamentoController.php.
 */
import type { Paginado, RespostaResource } from '@/types/api'
import type { FiltrosLancamentos, Lancamento } from '@/types/lancamento'
import type { DadosLancamentoApi } from '@/schemas/lancamento'
import type { DadosAjusteApi } from '@/schemas/ajuste'
import type { ResultadoLote } from '@/types/relatorio'
import { cliente } from './cliente'

export async function listarLancamentos(
  filtros: FiltrosLancamentos & { per_page?: number } = {},
): Promise<Paginado<Lancamento>> {
  const { data } = await cliente.get<Paginado<Lancamento>>('/lancamentos', { params: filtros })
  return data
}

export async function buscarLancamento(id: number): Promise<Lancamento> {
  const { data } = await cliente.get<RespostaResource<Lancamento>>(`/lancamentos/${id}`)
  return data.data
}

export async function criarLancamento(dados: DadosLancamentoApi): Promise<Lancamento> {
  const { data } = await cliente.post<RespostaResource<Lancamento>>('/lancamentos', dados)
  return data.data
}

export async function atualizarLancamento(
  id: number,
  dados: DadosLancamentoApi,
): Promise<Lancamento> {
  const { data } = await cliente.put<RespostaResource<Lancamento>>(`/lancamentos/${id}`, dados)
  return data.data
}

export async function excluirLancamento(id: number): Promise<void> {
  await cliente.delete(`/lancamentos/${id}`)
}

export async function aprovarLancamento(id: number): Promise<Lancamento> {
  const { data } = await cliente.post<RespostaResource<Lancamento>>(`/lancamentos/${id}/aprovar`)
  return data.data
}

export async function rejeitarLancamento(id: number, motivo: string): Promise<Lancamento> {
  const { data } = await cliente.post<RespostaResource<Lancamento>>(`/lancamentos/${id}/rejeitar`, {
    motivo,
  })
  return data.data
}

export async function desaprovarLancamento(id: number, motivo: string): Promise<Lancamento> {
  const { data } = await cliente.post<RespostaResource<Lancamento>>(
    `/lancamentos/${id}/desaprovar`,
    {
      motivo,
    },
  )
  return data.data
}

/**
 * [Spec 04 RN-14] Ajuste de lançamento aprovado de MÊS FECHADO: cria um rascunho AJUSTE com a
 * diferença (valor_final − original) no mês corrente. Mês aberto → 409 ("use Desaprovar").
 */
export async function ajustarLancamento(id: number, dados: DadosAjusteApi): Promise<Lancamento> {
  const { data } = await cliente.post<RespostaResource<Lancamento>>(
    `/lancamentos/${id}/ajustar`,
    dados,
  )
  return data.data
}

/**
 * [Spec 09 RN-08] Aprova vários rascunhos. Cada um passa por AprovarLancamento no backend; a
 * resposta diz quais aprovaram e quais falharam (com o motivo). [Invariante I1] quem aprova é
 * o usuário logado que clicou.
 */
export async function aprovarLote(ids: number[]): Promise<ResultadoLote> {
  const { data } = await cliente.post<RespostaResource<ResultadoLote>>(
    '/lancamentos/aprovar-lote',
    { ids },
  )
  return data.data
}
