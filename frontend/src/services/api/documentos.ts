/**
 * O QUE É: chamadas HTTP de documentos e da revisão (Spec 05 e 08, seção 7).
 * POR QUE EXISTE: a única camada que conhece URLs; views e composables chamam estas funções.
 * QUEM USA: views/documentos/*, composables/useExtractionStatus.ts.
 * CONCEITOS:
 *   - Envio: um arquivo por requisição (multipart) para ter progresso individual
 *     (`onUploadProgress` do Axios recebe bytes enviados / total).
 *   - 409 no envio = duplicado; o corpo traz `documento_id` do original.
 * VEJA TAMBÉM: backend/routes/api.php, src/types/documento.ts.
 */
import type { Paginado, RespostaResource } from '@/types/api'
import type { Documento, StatusDocumento, StatusLeve } from '@/types/documento'
import type { DadosAprovacaoApi } from '@/schemas/revisao'
import { cliente } from './cliente'

export async function enviarDocumento(
  arquivo: File,
  aoProgredir?: (percentual: number) => void,
  lancamentoId?: number | null,
): Promise<Documento> {
  const corpo = new FormData()
  corpo.append('arquivo', arquivo)
  const url =
    lancamentoId != null ? `/lancamentos/${lancamentoId}/documentos` : '/documentos'
  const { data } = await cliente.post<RespostaResource<Documento>>(
    url,
    corpo,
    {
      onUploadProgress: (evento) => {
        if (aoProgredir && evento.total) {
          aoProgredir(Math.round((evento.loaded * 100) / evento.total))
        }
      },
    },
  )
  return data.data
}

export async function listarDocumentos(
  filtros: { status?: StatusDocumento; page?: number; per_page?: number } = {},
): Promise<Paginado<Documento>> {
  const { data } = await cliente.get<Paginado<Documento>>('/documentos', { params: filtros })
  return data
}

export async function buscarDocumento(id: number): Promise<Documento> {
  const { data } = await cliente.get<RespostaResource<Documento>>(`/documentos/${id}`)
  return data.data
}

export async function statusDocumentos(ids: number[]): Promise<StatusLeve[]> {
  const { data } = await cliente.get<{ data: StatusLeve[] }>('/documentos/status', {
    params: { ids: ids.join(',') },
  })
  return data.data
}

/** [Spec 05 RN-17] Só comprovante já ligado a um gasto ou retorno. 409 sem vínculo ou em mês fechado. */
export async function excluirDocumento(id: number): Promise<void> {
  await cliente.delete(`/documentos/${id}`)
}

export async function reprocessarDocumento(id: number): Promise<Documento> {
  const { data } = await cliente.post<RespostaResource<Documento>>(`/documentos/${id}/reprocessar`)
  return data.data
}

export async function reabrirDocumento(id: number, motivo: string): Promise<Documento> {
  const { data } = await cliente.post<RespostaResource<Documento>>(`/documentos/${id}/reabrir`, {
    motivo,
  })
  return data.data
}

// ---- Revisão (Spec 08) ----

export interface InicioRevisao {
  documento: Documento
  outro_revisor: { nome: string; desde: string } | null
}

export async function iniciarRevisao(id: number, assumir = false): Promise<InicioRevisao> {
  const { data } = await cliente.post<InicioRevisao>(`/documentos/${id}/revisao/iniciar`, {
    assumir,
  })
  return data
}

export async function batimentoRevisao(id: number): Promise<void> {
  await cliente.post(`/documentos/${id}/revisao/batimento`)
}

export async function liberarRevisao(id: number): Promise<void> {
  await cliente.post(`/documentos/${id}/revisao/liberar`)
}

export async function salvarRevisao(
  id: number,
  version: number,
  dados: Record<string, unknown>,
): Promise<number> {
  const { data } = await cliente.put<{ version: number }>(`/documentos/${id}/revisao`, {
    version,
    dados,
  })
  return data.version
}

export async function aprovarRevisao(
  id: number,
  dados: DadosAprovacaoApi,
): Promise<{ documento: Documento }> {
  const { data } = await cliente.post<{ documento: Documento }>(
    `/documentos/${id}/revisao/aprovar`,
    dados,
  )
  return data
}

export async function copiarCamposParaLancamento(
  id: number,
  version: number,
  campos: Array<'valor_total' | 'data_emissao'>,
  valores: { valor_total?: string | null; data_emissao?: string | null },
): Promise<void> {
  await cliente.post(`/documentos/${id}/revisao/copiar-para-lancamento`, {
    version,
    campos,
    valores,
  })
}

export async function rejeitarRevisao(
  id: number,
  version: number,
  motivo: string,
): Promise<Documento> {
  const { data } = await cliente.post<RespostaResource<Documento>>(
    `/documentos/${id}/revisao/rejeitar`,
    { version, motivo },
  )
  return data.data
}
