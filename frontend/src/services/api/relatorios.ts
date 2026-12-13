/**
 * O QUE É: chamadas HTTP de relatórios, Dashboard e fechamento de mês (Spec 10).
 * POR QUE EXISTE: [Spec 13 RN-03] uma função tipada por operação; as views não usam axios.
 * QUEM USA: DashboardView, RelatoriosView, ModalFecharMes.
 * CONCEITOS:
 *   - CSV: baixado pelo axios como Blob (vai com o cookie da sessão e o cabeçalho da SPA) e
 *     entregue ao navegador por um link temporário (`URL.createObjectURL`).
 * VEJA TAMBÉM: backend/app/Http/Controllers/Api/V1/RelatorioController.php.
 */
import type { RespostaResource } from '@/types/api'
import type {
  Dashboard,
  FiltrosRelatorio,
  LinhaRanking,
  LinhaResumo,
  LinhaTotalTipo,
  PendenciasFechamento,
  PeriodoFechado,
  PontoEvolucao,
  RespostaRelatorio,
} from '@/types/relatorio'
import { cliente } from './cliente'

export async function buscarResumo(
  filtros: FiltrosRelatorio,
): Promise<RespostaRelatorio<LinhaResumo>> {
  const { data } = await cliente.get<RespostaRelatorio<LinhaResumo>>('/relatorios/resumo', {
    params: filtros,
  })
  return data
}

export async function buscarEvolucao(
  funcionarioId: number,
  filtros: FiltrosRelatorio,
): Promise<RespostaRelatorio<PontoEvolucao>> {
  const { data } = await cliente.get<RespostaRelatorio<PontoEvolucao>>(
    `/relatorios/evolucao/${funcionarioId}`,
    { params: filtros },
  )
  return data
}

export async function buscarRanking(
  filtros: FiltrosRelatorio,
): Promise<RespostaRelatorio<LinhaRanking>> {
  const { data } = await cliente.get<RespostaRelatorio<LinhaRanking>>('/relatorios/ranking', {
    params: filtros,
  })
  return data
}

export async function buscarTotaisPorTipo(
  filtros: FiltrosRelatorio,
): Promise<RespostaRelatorio<LinhaTotalTipo>> {
  const { data } = await cliente.get<RespostaRelatorio<LinhaTotalTipo>>(
    '/relatorios/totais-por-tipo',
    { params: filtros },
  )
  return data
}

export type RelatorioCsv = 'resumo' | 'ranking' | 'totais-por-tipo'

/** [Spec 10 RN-17] Baixa o CSV do relatório (mesmos filtros da tela) e dispara o download. */
export async function baixarCsv(relatorio: RelatorioCsv, filtros: FiltrosRelatorio): Promise<void> {
  const resposta = await cliente.get<Blob>(`/relatorios/${relatorio}`, {
    params: { ...filtros, formato: 'csv' },
    responseType: 'blob',
  })
  const disposicao = String(resposta.headers['content-disposition'] ?? '')
  const nome = /filename="([^"]+)"/.exec(disposicao)?.[1] ?? `${relatorio}.csv`

  const url = URL.createObjectURL(resposta.data)
  const link = document.createElement('a')
  link.href = url
  link.download = nome
  link.click()
  URL.revokeObjectURL(url)
}

export async function buscarDashboard(mes: string): Promise<Dashboard> {
  const { data } = await cliente.get<RespostaResource<Dashboard>>('/dashboard', { params: { mes } })
  return data.data
}

export async function listarPeriodosFechados(): Promise<PeriodoFechado[]> {
  const { data } = await cliente.get<RespostaResource<PeriodoFechado[]>>('/periodos-fechados')
  return data.data
}

export async function buscarPendencias(competencia: string): Promise<PendenciasFechamento> {
  const { data } = await cliente.get<RespostaResource<PendenciasFechamento>>(
    '/periodos-fechados/pendencias',
    { params: { competencia } },
  )
  return data.data
}

/** Só admin. 409 traz `pendencias` (ver corpoDoErro); 422 quando o mês ainda não terminou. */
export async function fecharPeriodo(competencia: string): Promise<PeriodoFechado> {
  const { data } = await cliente.post<RespostaResource<PeriodoFechado>>('/periodos-fechados', {
    competencia,
  })
  return data.data
}
