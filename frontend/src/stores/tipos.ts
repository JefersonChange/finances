/**
 * O QUE É: cache da lista de tipos de lançamento.
 * POR QUE EXISTE: [Spec 03 seção 8] a lista de tipos é usada no formulário de lançamento, nos
 *   filtros e na tela de Tipos. Buscar uma vez e reaproveitar evita uma chamada por tela.
 *   Depois de criar, editar ou excluir um tipo, o cache é invalidado e recarregado.
 * QUEM USA: TiposView, LancamentoFormView, LancamentosView (filtro).
 * CONCEITOS:
 *   - [Vue] Pinia setup store como cache: `carregar()` só chama a API se ainda não carregou
 *     (ou se `forcar = true`). Chamadas simultâneas reaproveitam a mesma Promise.
 *   - [Vue] computed: listas derivadas por direção, recalculadas só quando a lista muda.
 */
import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import * as api from '@/services/api/tiposLancamento'
import type { DadosTipoLancamento } from '@/schemas/tipoLancamento'
import type { Direcao, TipoLancamento } from '@/types/lancamento'

export const useTiposStore = defineStore('tipos', () => {
  const tipos = ref<TipoLancamento[]>([])
  const carregado = ref(false)
  let emAndamento: Promise<void> | null = null

  async function carregar(forcar = false): Promise<void> {
    if (carregado.value && !forcar) {
      return
    }
    emAndamento ??= api
      .listarTipos()
      .then((lista) => {
        tipos.value = lista
        carregado.value = true
      })
      .finally(() => {
        emAndamento = null
      })
    return emAndamento
  }

  const porDirecao = computed(() => ({
    CUSTO: tipos.value.filter((t) => t.direcao === 'CUSTO'),
    RETORNO: tipos.value.filter((t) => t.direcao === 'RETORNO'),
  }))

  const ativos = computed(() => tipos.value.filter((t) => t.ativo))

  function daDirecao(direcao: Direcao): TipoLancamento[] {
    return porDirecao.value[direcao]
  }

  async function salvar(dados: DadosTipoLancamento, id?: number): Promise<TipoLancamento> {
    const tipo = id ? await api.atualizarTipo(id, dados) : await api.criarTipo(dados)
    await carregar(true)
    return tipo
  }

  async function excluir(id: number): Promise<void> {
    await api.excluirTipo(id)
    await carregar(true)
  }

  return { tipos, carregado, carregar, porDirecao, ativos, daDirecao, salvar, excluir }
})
