/**
 * O QUE É: tipos do funcionário, espelhando o FuncionarioResource do Laravel (Spec 02).
 * POR QUE EXISTE: o TypeScript avisa se o front usar um campo que a API não manda.
 * VEJA TAMBÉM: backend/app/Http/Resources/FuncionarioResource.php.
 */

export interface Funcionario {
  id: number
  nome: string
  /** Completo para admin; mascarado ("***.456.789-**") para os outros papéis (Spec 02 RN-05). */
  cpf: string
  cargo: string
  centro_custo: string | null
  ativo: boolean
  admitido_em: string
  desligado_em: string | null
  created_at: string | null
  updated_at: string | null
}

export interface FiltrosFuncionarios {
  nome?: string
  cargo?: string
  ativo?: '1' | '0'
  page?: number
}

/** Uma linha da linha do tempo: a parte do funcionário num lançamento aprovado. */
export interface ItemLinhaDoTempo {
  lancamento_id: number
  data_competencia: string
  descricao: string
  tipo: string
  direcao: 'CUSTO' | 'RETORNO'
  origem: string
  valor: string
  percentual: string
  valor_parte: string
}
