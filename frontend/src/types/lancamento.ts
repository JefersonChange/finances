/**
 * O QUE É: tipos de tipo de lançamento e lançamento, espelhando os Resources (Specs 03, 04).
 * POR QUE EXISTE: [Invariante I5] dinheiro vem da API como TEXTO decimal ("1234.56"); o tipo
 *   `string` lembra que ele nunca deve virar float.
 * VEJA TAMBÉM: backend/app/Http/Resources/LancamentoResource.php, TipoLancamentoResource.php.
 */

/** Valores idênticos aos Enums do backend (app/Enums). */
export type Direcao = 'CUSTO' | 'RETORNO'
export type StatusLancamento = 'RASCUNHO' | 'APROVADO' | 'REJEITADO'
export type OrigemLancamento = 'FORM' | 'MCP' | 'AJUSTE'

export interface TipoLancamento {
  id: number
  nome: string
  direcao: Direcao
  descricao: string | null
  ativo: boolean
}

export interface Lancamento {
  id: number
  /** [Invariante I3] Todo lançamento pertence a exatamente um item (ADR 12). */
  item_id: number
  /** Só vem quando a API carregou a relação (id e nome). */
  item?: { id: number; nome: string }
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
  documentos?: { id: number; nome_original: string; status: string; erro: unknown }[]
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
  created_at: string | null
  updated_at: string | null
}

export interface FiltrosLancamentos {
  item_id?: number
  tipo_id?: number
  direcao?: Direcao
  status?: StatusLancamento
  origem?: OrigemLancamento
  de?: string
  ate?: string
  q?: string
  page?: number
  /** [Spec 04 RN-20] true = só lançamentos sem nenhum comprovante. */
  sem_comprovante?: boolean
}

export const ROTULO_DIRECAO: Record<Direcao, string> = { CUSTO: 'Custo', RETORNO: 'Retorno' }
export const ROTULO_STATUS: Record<StatusLancamento, string> = {
  RASCUNHO: 'Rascunho',
  APROVADO: 'Aprovado',
  REJEITADO: 'Rejeitado',
}
export const ROTULO_ORIGEM: Record<OrigemLancamento, string> = {
  FORM: 'Formulário',
  MCP: 'MCP',
  AJUSTE: 'Ajuste',
}
