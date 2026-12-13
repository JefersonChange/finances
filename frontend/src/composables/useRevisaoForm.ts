/**
 * O QUE É: estado e regras do formulário da revisão: cabeçalho, itens, os três modos de lançar e a
 *   montagem do que vai para a API.
 * POR QUE EXISTE: [Spec 08 RN-06 a RN-08] a lógica dos modos é a parte mais delicada da tela; fora
 *   do componente ela é testável sem navegador (useRevisaoForm.spec.ts).
 * QUEM USA: views/documentos/RevisaoView.vue.
 * CONCEITOS:
 *   - Modos (RN-06):
 *       nota     → 1 lançamento com o total da nota (padrão; serve para nota de 200 itens);
 *       item     → 1 lançamento por item (valor = valor do item);
 *       agrupado → a pessoa cria N lançamentos e escolhe o destino de cada item.
 *     Em "item" e "agrupado", item sem destino precisa ser marcado "ignorado" com motivo (RN-08).
 *   - [Invariante I5] Todo dinheiro aqui é Centavos (inteiro). Soma com `+` de inteiros é exata.
 *   - Erros usam o MESMO caminho do backend ("lancamentos.0.valor", "ignorados.1.motivo"): o 422
 *     da API e a validação local caem no mesmo lugar da tela.
 *   - [Vue] reactive/ref/computed: estado do formulário e somas ao vivo.
 *   - Rascunho (RN-09): `serializar()` / `restaurar()` guardam e recuperam tudo, inclusive o modo.
 * VEJA TAMBÉM: schemas/revisao.ts, backend/app/Actions/Revisao/AprovarDocumento.php.
 */
import { computed, reactive, ref } from 'vue'
import type { LinhaRateioForm } from '@/components/lancamentos/RateioEditor.vue'
import { paraApiAprovacao, schemaAprovacao, type DadosAprovacaoApi } from '@/schemas/revisao'
import type { Extracao } from '@/types/documento'
import { centavos, decimalParaCentavos, type Centavos } from '@/utils/dinheiro'
import { hojeIso } from '@/utils/formatar'

export type ModoRevisao = 'nota' | 'item' | 'agrupado'
export const IGNORADO = 'ignorado' as const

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
  /** Índice do lançamento de destino (modo agrupado) ou 'ignorado'. */
  destino: number | typeof IGNORADO
  motivo: string
}

export interface LancamentoForm {
  tipo_id: number | null
  descricao: string
  /** Só é digitado no modo "nota"; nos outros é a soma dos itens. */
  valor: Centavos | null
  data_competencia: string
  rateios: LinhaRateioForm[]
}

interface Rascunho {
  modo: ModoRevisao
  cabecalho: CabecalhoForm
  itens: ItemForm[]
  lancamentos: LancamentoForm[]
}

function decimalOuNulo(texto: string | null | undefined): Centavos | null {
  if (!texto) return null
  try {
    return decimalParaCentavos(texto)
  } catch {
    return null
  }
}

function lancamentoVazio(
  descricao: string,
  dataCompetencia: string,
  valor: Centavos | null = null,
): LancamentoForm {
  return { tipo_id: null, descricao, valor, data_competencia: dataCompetencia, rateios: [] }
}

export function useRevisaoForm() {
  const modo = ref<ModoRevisao>('nota')
  const cabecalho = reactive<CabecalhoForm>({
    valor_total: null,
    emitente_cnpj: null,
    emitente_nome: null,
    data_emissao: null,
    numero: null,
  })
  const itens = ref<ItemForm[]>([])
  const lancamentos = ref<LancamentoForm[]>([lancamentoVazio('', hojeIso())])
  const erros = ref<Record<string, string>>({})

  const descricaoPadrao = computed(() =>
    [cabecalho.emitente_nome, cabecalho.numero ? `NF ${cabecalho.numero}` : null]
      .filter(Boolean)
      .join(' — '),
  )
  const competenciaPadrao = computed(() => cabecalho.data_emissao ?? hojeIso())

  /** Preenche a partir do que a extração encontrou. */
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
      destino: 0,
      motivo: '',
    }))
    trocarModo('nota')
  }

  /** Recria os lançamentos conforme o modo (RN-06). */
  function trocarModo(novo: ModoRevisao) {
    modo.value = novo
    const data = competenciaPadrao.value
    if (novo === 'nota') {
      lancamentos.value = [lancamentoVazio(descricaoPadrao.value, data, cabecalho.valor_total)]
    } else if (novo === 'item') {
      lancamentos.value = itens.value.map((i) => lancamentoVazio(i.descricao, data))
      itens.value.forEach((item, indice) => {
        item.destino = indice
      })
    } else {
      lancamentos.value = [lancamentoVazio(descricaoPadrao.value, data)]
      itens.value.forEach((item) => {
        item.destino = 0
      })
    }
    erros.value = {}
  }

  function adicionarGrupo() {
    lancamentos.value.push(
      lancamentoVazio(
        `${descricaoPadrao.value} (${lancamentos.value.length + 1})`,
        competenciaPadrao.value,
      ),
    )
  }

  function removerGrupo(indice: number) {
    if (lancamentos.value.length <= 1) return
    lancamentos.value.splice(indice, 1)
    for (const item of itens.value) {
      if (item.destino === indice) item.destino = IGNORADO
      else if (typeof item.destino === 'number' && item.destino > indice) item.destino--
    }
  }

  /** Itens que cada lançamento cobre (vazio no modo "nota"). */
  function indicesDo(lancamento: number): number[] {
    if (modo.value === 'nota') return []
    return itens.value.flatMap((item, i) => (item.destino === lancamento ? [i] : []))
  }

  /** Valor efetivo de cada lançamento: digitado (nota) ou Σ dos itens (item/agrupado). */
  const valores = computed<(Centavos | null)[]>(() =>
    lancamentos.value.map((l, indice) => {
      if (modo.value === 'nota') return l.valor
      const soma = indicesDo(indice).reduce((s, i) => s + (itens.value[i]?.valor ?? 0), 0)
      return soma > 0 ? centavos(soma) : null
    }),
  )

  const soma = computed(() => centavos(valores.value.reduce<number>((s, v) => s + (v ?? 0), 0)))
  const diferenca = computed(() => (cabecalho.valor_total ?? 0) - soma.value)

  const ignorados = computed(() =>
    modo.value === 'nota'
      ? []
      : itens.value.flatMap((item, indice) =>
          item.destino === IGNORADO ? [{ indice, motivo: item.motivo }] : [],
        ),
  )

  /** Valida com o schema (mesmo do backend) e devolve o corpo da API, ou null com `erros`. */
  function montar(version: number): DadosAprovacaoApi | null {
    const candidato = {
      campos: { ...cabecalho },
      lancamentos: lancamentos.value.map((l, i) => ({
        tipo_id: l.tipo_id,
        descricao: l.descricao,
        valor: valores.value[i],
        data_competencia: l.data_competencia,
        itens_indices: indicesDo(i),
        rateios: l.rateios,
      })),
      ignorados: ignorados.value,
    }
    const resultado = schemaAprovacao.safeParse(candidato)
    const novos: Record<string, string> = {}
    if (!resultado.success) {
      for (const problema of resultado.error.issues) {
        const caminho = problema.path.join('.')
        novos[caminho] ??= problema.message
      }
    }
    if (cabecalho.valor_total !== null && diferenca.value < 0) {
      novos.lancamentos = 'A soma dos lançamentos passa do total da nota.'
    }
    erros.value = novos
    return resultado.success && Object.keys(novos).length === 0
      ? paraApiAprovacao(resultado.data, version)
      : null
  }

  function serializar(): Rascunho {
    return JSON.parse(
      JSON.stringify({
        modo: modo.value,
        cabecalho,
        itens: itens.value,
        lancamentos: lancamentos.value,
      }),
    ) as Rascunho
  }

  function restaurar(dados: unknown): boolean {
    const r = dados as Partial<Rascunho> | null
    if (!r || !r.modo || !r.cabecalho || !Array.isArray(r.itens) || !Array.isArray(r.lancamentos))
      return false
    modo.value = r.modo
    Object.assign(cabecalho, r.cabecalho)
    itens.value = r.itens
    lancamentos.value = r.lancamentos
    return true
  }

  return {
    modo,
    cabecalho,
    itens,
    lancamentos,
    erros,
    valores,
    soma,
    diferenca,
    ignorados,
    preencher,
    trocarModo,
    adicionarGrupo,
    removerGrupo,
    indicesDo,
    montar,
    serializar,
    restaurar,
  }
}
