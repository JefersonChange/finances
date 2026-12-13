/**
 * O QUE É: tipos do item, espelhando o ItemResource do Laravel (Spec 02).
 * POR QUE EXISTE: o TypeScript avisa se o front usar um campo que a API não manda.
 * CONCEITOS:
 *   - Item é o que a pessoa controla: cartão de crédito, curso, carro, contrato... (ADR 12).
 *     Não confundir com os "itens da nota" (linhas de um documento fiscal, Spec 06).
 * VEJA TAMBÉM: backend/app/Http/Resources/ItemResource.php.
 */

export interface Item {
  id: number
  nome: string
  descricao: string | null
  ativo: boolean
  created_at: string | null
  updated_at: string | null
}

export interface FiltrosItens {
  nome?: string
  ativo?: '1' | '0'
  page?: number
}

/** Uma linha da linha do tempo: um lançamento aprovado do item, com o valor inteiro (ADR 12). */
export interface EntradaLinhaDoTempo {
  lancamento_id: number
  data_competencia: string
  descricao: string
  tipo: string
  direcao: 'CUSTO' | 'RETORNO'
  origem: string
  valor: string
}
