/**
 * O QUE É: tipos de tipo de lançamento, lançamento e rateio, espelhando os Resources (Specs 03, 04).
 * POR QUE EXISTE: [Invariante I5] dinheiro vem da API como TEXTO decimal ("1234.56"); o tipo
 *   `string` lembra que ele nunca deve virar float.
 * VEJA TAMBÉM: backend/app/Http/Resources/LancamentoResource.php, TipoLancamentoResource.php.
 */

/** Valores idênticos aos Enums do backend (app/Enums). */
export type Direcao = 'CUSTO' | 'RETORNO'
export type StatusLancamento = 'RASCUNHO' | 'APROVADO' | 'REJEITADO'
export type OrigemLancamento = 'FORM' | 'DOCUMENTO' | 'MCP' | 'RECORRENTE' | 'AJUSTE'

export interface TipoLancamento {
  id: number
  nome: string
  direcao: Direcao
  descricao: string | null
  ativo: boolean
}

export interface LinhaRateioApi {
  funcionario_id: number
  funcionario_nome: string | null
  percentual: string
  /** Calculado pela view partes_rateio do banco (Spec 04 RN-11). */
  valor_parte: string | null
}

export interface Lancamento {
  id: number
  tipo: TipoLancamento
  direcao: Direcao | null
  descricao: string
  valor: string
  data_competencia: string
  data_pagamento: string | null
  observacao: string | null
  origem: OrigemLancamento
  status: StatusLancamento
  /** [Spec 10 RN-16] mês aberto → Desaprovar; mês fechado → Ajustar. */
  mes_fechado: boolean
  documento_id: number | null
  ajusta_lancamento_id: number | null
  criado_por: number | null
  aprovado_por: number | null
  aprovado_em: string | null
  rejeitado_por: number | null
  rejeitado_em: string | null
  motivo_rejeicao: string | null
  desaprovado_por: number | null
  desaprovado_em: string | null
  motivo_desaprovacao: string | null
  rateios: LinhaRateioApi[]
  created_at: string | null
  updated_at: string | null
}

export interface FiltrosLancamentos {
  funcionario_id?: number
  tipo_id?: number
  direcao?: Direcao
  status?: StatusLancamento
  origem?: OrigemLancamento
  de?: string
  ate?: string
  q?: string
  page?: number
}

export const ROTULO_DIRECAO: Record<Direcao, string> = { CUSTO: 'Gasto', RETORNO: 'Retorno' }
export const ROTULO_STATUS: Record<StatusLancamento, string> = {
  RASCUNHO: 'Rascunho',
  APROVADO: 'Aprovado',
  REJEITADO: 'Rejeitado',
}
export const ROTULO_ORIGEM: Record<OrigemLancamento, string> = {
  FORM: 'Formulário',
  DOCUMENTO: 'Documento',
  MCP: 'MCP',
  RECORRENTE: 'Recorrente',
  AJUSTE: 'Ajuste',
}
