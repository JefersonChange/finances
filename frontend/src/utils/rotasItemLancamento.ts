/**
 * O QUE É: nomes de rotas e rótulos de custos/retornos dentro do funcionário.
 * POR QUE EXISTE: [Spec 02/04 seção 8] cada direção tem lista e formulário em
 *   /funcionarios/:id/custos ou /retornos. O cadastro começa pelo tipo daquela direção.
 * QUEM USA: router, LancamentoFormView, FuncionarioLancamentosView, FuncionariosView, RevisaoView.
 */
import type { RouteLocationRaw } from 'vue-router'
import type { Direcao } from '@/types/lancamento'

const CUSTO = {
  lista: 'funcionario-custos',
  novo: 'funcionario-custo-novo',
  editar: 'funcionario-custo-editar',
} as const

const RETORNO = {
  lista: 'funcionario-retornos',
  novo: 'funcionario-retorno-novo',
  editar: 'funcionario-retorno-editar',
} as const

export function rotasPorDirecao(direcao: Direcao) {
  return direcao === 'CUSTO' ? CUSTO : RETORNO
}

export function rotuloLista(direcao: Direcao): string {
  return direcao === 'CUSTO' ? 'Custos' : 'Retornos'
}

export function rotuloTipo(direcao: Direcao): string {
  return direcao === 'CUSTO' ? 'Tipo de custo' : 'Tipo de retorno'
}

export function rotuloNovo(direcao: Direcao): string {
  return direcao === 'CUSTO' ? 'Novo custo' : 'Novo retorno'
}

export function rotuloEditar(direcao: Direcao): string {
  return direcao === 'CUSTO' ? 'Editar custo' : 'Editar retorno'
}

export function rotuloAdicionar(direcao: Direcao): string {
  return direcao === 'CUSTO' ? 'Adicionar custo' : 'Adicionar retorno'
}

export function rotaLista(funcionarioId: number, direcao: Direcao): RouteLocationRaw {
  const r = rotasPorDirecao(direcao)
  return { name: r.lista, params: { funcionarioId: String(funcionarioId) } }
}

export function rotaNovo(funcionarioId: number, direcao: Direcao): RouteLocationRaw {
  const r = rotasPorDirecao(direcao)
  return { name: r.novo, params: { funcionarioId: String(funcionarioId) } }
}

export function rotaEditar(
  funcionarioId: number,
  direcao: Direcao,
  lancamentoId: number,
): RouteLocationRaw {
  const r = rotasPorDirecao(direcao)
  return {
    name: r.editar,
    params: { funcionarioId: String(funcionarioId), id: String(lancamentoId) },
  }
}

/** Monta o link de edição a partir de um lançamento (usa o 1º rateio como contexto do funcionário). */
export function rotaEditarDeLancamento(
  lancamentoId: number,
  direcao: Direcao,
  funcionarioId: number | null | undefined,
): RouteLocationRaw | null {
  if (funcionarioId == null || funcionarioId <= 0) {
    return null
  }
  return rotaEditar(funcionarioId, direcao, lancamentoId)
}
