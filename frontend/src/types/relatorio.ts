/**
 * O QUE É: tipos das respostas de relatórios, Dashboard, meses fechados e recorrências.
 * POR QUE EXISTE: [Spec 10 seção 7, Spec 09 seção 7] espelham o JSON do backend.
 *   [Invariante I5] dinheiro e ROI chegam como TEXTO decimal ("1234.56", "0.2500"), nunca number.
 *   [ADR 5] a tela só formata: nenhum total é somado aqui.
 * QUEM USA: services/api/relatorios.ts, services/api/recorrencias.ts, views de relatórios e recorrências.
 */
import type { Direcao } from './lancamento'

export type BaseData = 'competencia' | 'pagamento'

export interface FiltrosRelatorio {
  de?: string // AAAA-MM
  ate?: string // AAAA-MM
  base?: BaseData
  funcionario_id?: number
  direcao?: Direcao
}

export interface MesFechadoResumo {
  competencia: string
  snapshot_hash: string
}

export interface MetaRelatorio {
  de: string
  ate: string
  base: BaseData
  base_descricao: string
  sem_data_pagamento: number
  meses_fechados: MesFechadoResumo[]
}

export interface RespostaRelatorio<T> {
  data: T[]
  meta: MetaRelatorio
}

export interface LinhaResumo {
  funcionario_id: number
  funcionario: string
  mes: string
  investimento: string
  retorno: string
  saldo: string
  roi: string | null
}

export interface PontoEvolucao {
  mes: string
  investimento: string
  retorno: string
  saldo: string
  roi: string | null
}

export interface LinhaRanking {
  posicao: number
  funcionario_id: number
  funcionario: string
  investimento: string
  retorno: string
  saldo: string
  roi: string | null
}

export interface LinhaTotalTipo {
  tipo_id: number
  tipo: string
  direcao: Direcao
  quantidade: number
  total: string
}

export interface TaxaCorrecaoLinha {
  extraidos: number
  corrigidos: number
  taxa: string | null
}

export interface TaxaCorrecao {
  dias: number
  geral: TaxaCorrecaoLinha
  por_campo: (TaxaCorrecaoLinha & { campo: string })[]
  por_fonte: (TaxaCorrecaoLinha & { fonte: string })[]
}

export interface Dashboard {
  mes: string
  investimento: string
  retorno: string
  saldo: string
  roi: string | null
  documentos_pendentes: number
  rascunhos_pendentes: number
  fechado: boolean
  ranking: LinhaRanking[]
  taxa_correcao: TaxaCorrecao
}

export interface PeriodoFechado {
  competencia: string
  fechado_por: number
  fechado_em: string
  snapshot_hash: string
}

export interface PendenciasFechamento {
  rascunhos: { id: number; descricao: string; valor: string; data_competencia: string }[]
  documentos: { id: number; nome_original: string; status: string; data_emissao: string }[]
}

export interface Recorrencia {
  id: number
  funcionario: { id: number; nome: string; ativo: boolean }
  tipo: { id: number; nome: string; direcao: Direcao }
  descricao: string
  valor: string
  dia_do_mes: number
  inicio: string
  fim: string | null
  ativo: boolean
}

export interface ResultadoLote {
  aprovados: number[]
  falhas: { id: number; motivo: string }[]
}
