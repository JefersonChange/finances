/**
 * O QUE É: nomes de rotas e rótulos de custos/retornos dentro do item.
 * POR QUE EXISTE: [Spec 02/04 seção 8] cada direção tem lista e formulário em
 *   /itens/:id/custos ou /retornos. O cadastro começa pelo tipo daquela direção.
 * QUEM USA: router, LancamentoFormView, ItemLancamentosView, ItensView, RevisaoView.
 */
import type { RouteLocationRaw } from 'vue-router'
import type { Direcao } from '@/types/lancamento'

const CUSTO = {
  lista: 'item-custos',
  novo: 'item-custo-novo',
  editar: 'item-custo-editar',
} as const

const RETORNO = {
  lista: 'item-retornos',
  novo: 'item-retorno-novo',
  editar: 'item-retorno-editar',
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

export function rotaLista(itemId: number, direcao: Direcao): RouteLocationRaw {
  const r = rotasPorDirecao(direcao)
  return { name: r.lista, params: { itemId: String(itemId) } }
}

export function rotaNovo(itemId: number, direcao: Direcao): RouteLocationRaw {
  const r = rotasPorDirecao(direcao)
  return { name: r.novo, params: { itemId: String(itemId) } }
}

export function rotaEditar(
  itemId: number,
  direcao: Direcao,
  lancamentoId: number,
): RouteLocationRaw {
  const r = rotasPorDirecao(direcao)
  return {
    name: r.editar,
    params: { itemId: String(itemId), id: String(lancamentoId) },
  }
}

/** Monta o link de edição a partir de um lançamento e do item dele ([Invariante I3]). */
export function rotaEditarDeLancamento(
  lancamentoId: number,
  direcao: Direcao,
  itemId: number | null | undefined,
): RouteLocationRaw | null {
  if (itemId == null || itemId <= 0) {
    return null
  }
  return rotaEditar(itemId, direcao, lancamentoId)
}
