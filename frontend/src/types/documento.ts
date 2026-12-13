/**
 * O QUE É: tipos TypeScript dos documentos (comprovantes) como a API os devolve.
 * POR QUE EXISTE: espelham o DocumentoResource do Laravel (Spec 05 seção 7, Spec 08 seção 6).
 * QUEM USA: services/api/documentos.ts, views/documentos/*, components/documentos/*.
 * CONCEITOS:
 *   - Valores de dinheiro chegam como TEXTO decimal ("95.00") e só viram centavos em
 *     utils/dinheiro.ts (Invariante I5).
 *   - `confianca` chega como texto "0.80" (Spec 07 RN-09): calculada por regras, nunca pelo modelo.
 *   - `bbox` é um retângulo em frações 0–1 da página (texto "0.1234"), para a sobreposição SVG.
 * VEJA TAMBÉM: backend/app/Http/Resources/DocumentoResource.php, backend/app/Extracao/CampoExtraido.php.
 */

export type StatusDocumento =
  | 'RECEBIDO'
  | 'NORMALIZANDO'
  | 'EXTRAINDO'
  | 'AGUARDANDO_REVISAO'
  | 'APROVADO'
  | 'REJEITADO'
  | 'FALHA'

export type FormatoDocumento = 'NFE_XML' | 'PDF' | 'IMAGEM'
export type FonteCampo = 'XML' | 'PDF_TEXTO' | 'MODELO'

export const ROTULO_STATUS_DOCUMENTO: Record<StatusDocumento, string> = {
  RECEBIDO: 'Recebido',
  NORMALIZANDO: 'Preparando',
  EXTRAINDO: 'Lendo dados',
  AGUARDANDO_REVISAO: 'Aguardando revisão',
  APROVADO: 'Aprovado',
  REJEITADO: 'Rejeitado',
  FALHA: 'Falha',
}

export const ROTULO_FONTE: Record<FonteCampo, string> = {
  XML: 'XML',
  PDF_TEXTO: 'Texto do PDF',
  MODELO: 'Modelo local',
}

/** Status em que o documento ainda está sendo processado (o polling continua). */
export const STATUS_EM_PROCESSAMENTO: readonly StatusDocumento[] = [
  'RECEBIDO',
  'NORMALIZANDO',
  'EXTRAINDO',
]

export interface BBox {
  pagina: number
  x: string
  y: string
  w: string
  h: string
}

export interface CampoExtraido {
  valor: string | null
  confianca: string
  fonte: FonteCampo
  bbox: BBox | null
}

export type ItemExtraido = Record<
  'descricao' | 'quantidade' | 'valor_unitario' | 'valor_total',
  CampoExtraido
>

export interface Extracao {
  versao: number
  campos: Record<string, CampoExtraido>
  itens: ItemExtraido[]
  avisos: { codigo: string; detalhe: string }[]
  estrategias: { nome: string; ms: number; sucesso: boolean; motivo?: string }[]
  /** Rascunho salvo pelo revisor (Spec 08 RN-09). */
  revisao?: { salvo_por: number; salvo_em: string; dados: Record<string, unknown> }
}

export interface ErroDocumento {
  codigo: string
  mensagem: string
  documento_id?: number
}

export interface PaginaImagem {
  numero: number
  largura: number
  altura: number
  url: string
}

export interface Documento {
  id: number
  formato: FormatoDocumento
  nome_original: string
  status: StatusDocumento
  version: number
  paginas: number | null
  chave_acesso: string | null
  erro: ErroDocumento | null
  motivo_rejeicao: string | null
  revisando_por: { id: number; nome: string | null; desde: string } | null
  lancamento_id?: number
  lancamento?: {
    id: number
    descricao: string
    valor: string
    status: string
    tipo: { id: number; nome: string; direcao: 'CUSTO' | 'RETORNO' } | null
    /** [Invariante I3] O item do lançamento dono do anexo. */
    item_id: number
  } | null
  enviado_por: { id: number; nome: string }
  created_at: string | null
  updated_at: string | null
  /** Só no detalhe e só para admin/revisor (Q05.4). */
  arquivo_url?: string
  paginas_imagens?: PaginaImagem[]
  extracao?: Extracao | null
}

export interface StatusLeve {
  id: number
  status: StatusDocumento
  version: number
  erro: ErroDocumento | null
  revisando_por: string | null
}
