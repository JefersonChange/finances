/**
 * O QUE É: estado da conferência do anexo: cabeçalho fiscal e itens só para conferir o total.
 * POR QUE EXISTE: [Spec 08 / ADR 11] tipo e rateio NÃO ficam nesta tela; o lançamento já existe.
 * QUEM USA: views/documentos/RevisaoView.vue.
 * VEJA TAMBÉM: schemas/revisao.ts.
 */
import { reactive, ref } from 'vue'
import { paraApiAprovacao, schemaAprovacao, type DadosAprovacaoApi } from '@/schemas/revisao'
import type { Extracao } from '@/types/documento'
import { decimalParaCentavos, type Centavos } from '@/utils/dinheiro'

export interface CabecalhoForm {
  valor_total: Centavos | null
  emitente_cnpj: string | null
  emitente_nome: string | null
  data_emissao: string | null
  numero: string | null
}

export interface ItemForm {
  descricao: string
  valor: Centavos | null
}

interface Rascunho {
  cabecalho: CabecalhoForm
  itens: ItemForm[]
}

function decimalOuNulo(texto: string | null | undefined): Centavos | null {
  if (!texto) return null
  try {
    return decimalParaCentavos(texto)
  } catch {
    return null
  }
}

export function useRevisaoForm() {
  const cabecalho = reactive<CabecalhoForm>({
    valor_total: null,
    emitente_cnpj: null,
    emitente_nome: null,
    data_emissao: null,
    numero: null,
  })
  const itens = ref<ItemForm[]>([])
  const erros = ref<Record<string, string>>({})

  function preencher(extracao: Extracao | null | undefined) {
    const c = extracao?.campos ?? {}
    cabecalho.valor_total = decimalOuNulo(c.valor_total?.valor)
    cabecalho.emitente_cnpj = c.emitente_cnpj?.valor ?? null
    cabecalho.emitente_nome = c.emitente_nome?.valor ?? null
    cabecalho.data_emissao = c.data_emissao?.valor ?? null
    cabecalho.numero = c.numero?.valor ?? null
    itens.value = (extracao?.itens ?? []).map((item) => ({
      descricao: item.descricao?.valor ?? '',
      valor: decimalOuNulo(item.valor_total?.valor),
    }))
  }

  function montar(version: number): DadosAprovacaoApi | null {
    const resultado = schemaAprovacao.safeParse({ campos: { ...cabecalho } })
    const novos: Record<string, string> = {}
    if (!resultado.success) {
      for (const problema of resultado.error.issues) {
        novos[problema.path.join('.')] ??= problema.message
      }
    }
    erros.value = novos
    return resultado.success ? paraApiAprovacao(resultado.data, version) : null
  }

  function serializar(): Rascunho {
    return JSON.parse(JSON.stringify({ cabecalho, itens: itens.value })) as Rascunho
  }

  function restaurar(dados: unknown): boolean {
    const r = dados as Partial<Rascunho> | null
    if (!r || !r.cabecalho || !Array.isArray(r.itens)) return false
    Object.assign(cabecalho, r.cabecalho)
    itens.value = r.itens
    return true
  }

  return { cabecalho, itens, erros, preencher, montar, serializar, restaurar }
}
