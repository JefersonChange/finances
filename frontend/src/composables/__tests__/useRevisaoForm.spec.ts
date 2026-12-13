/**
 * PROVA: [Spec 08 RN-06 a RN-08] os três modos montam o corpo certo para a API, a soma não passa
 *   do total, item fora de lançamento exige motivo e o rascunho volta igual.
 */
import { describe, expect, it } from 'vitest'
import { IGNORADO, useRevisaoForm } from '../useRevisaoForm'
import type { Extracao } from '@/types/documento'

const campo = (valor: string) => ({ valor, confianca: '1.00', fonte: 'XML' as const, bbox: null })
const extracao: Extracao = {
  versao: 1,
  campos: {
    valor_total: campo('95.00'),
    emitente_nome: campo('Papelaria Exemplo'),
    numero: campo('4521'),
    data_emissao: campo('2026-11-10'),
  },
  itens: [
    {
      descricao: campo('Caderno'),
      quantidade: campo('4'),
      valor_unitario: campo('15'),
      valor_total: campo('60.00'),
    },
    {
      descricao: campo('Caneta'),
      quantidade: campo('2'),
      valor_unitario: campo('20'),
      valor_total: campo('40.00'),
    },
  ],
  avisos: [],
  estrategias: [],
}
const rateio = [{ funcionario_id: 7, percentual: '100.00' }]

describe('useRevisaoForm', () => {
  it('modo "nota": 1 lançamento com o total, descrição e competência sugeridas', () => {
    const f = useRevisaoForm()
    f.preencher(extracao)
    f.lancamentos.value[0]!.tipo_id = 3
    f.lancamentos.value[0]!.rateios = rateio

    expect(f.montar(4)).toEqual({
      version: 4,
      campos: expect.objectContaining({ valor_total: '95.00' }),
      lancamentos: [
        {
          tipo_id: 3,
          descricao: 'Papelaria Exemplo — NF 4521',
          valor: '95.00',
          data_competencia: '2026-11-10',
          itens_indices: [],
          rateios: rateio,
        },
      ],
      ignorados: [],
    })
  })

  it('modo "item": soma dos itens (100) passa do total (95) → erro local, nada é enviado', () => {
    const f = useRevisaoForm()
    f.preencher(extracao)
    f.trocarModo('item')
    f.lancamentos.value.forEach((l) => {
      l.tipo_id = 3
      l.rateios = rateio
    })

    expect(f.montar(1)).toBeNull()
    expect(f.erros.value.lancamentos).toContain('passa do total')

    // A pessoa ajusta o desconto no item 2 → 60 + 35 = 95.
    f.itens.value[1]!.valor = 3500 as never
    expect(f.montar(1)?.lancamentos.map((l) => [l.valor, l.itens_indices])).toEqual([
      ['60.00', [0]],
      ['35.00', [1]],
    ])
  })

  it('item ignorado precisa de motivo (mesmo caminho de erro do backend)', () => {
    const f = useRevisaoForm()
    f.preencher(extracao)
    f.trocarModo('agrupado')
    f.lancamentos.value[0]!.tipo_id = 3
    f.lancamentos.value[0]!.rateios = rateio
    f.itens.value[1]!.destino = IGNORADO

    expect(f.montar(1)).toBeNull()
    expect(f.erros.value['ignorados.0.motivo']).toBeDefined()

    f.itens.value[1]!.motivo = 'Uso pessoal'
    expect(f.montar(1)?.ignorados).toEqual([{ indice: 1, motivo: 'Uso pessoal' }])
  })

  it('remover um grupo manda os itens dele para "ignorado" e reindexa os outros', () => {
    const f = useRevisaoForm()
    f.preencher(extracao)
    f.trocarModo('agrupado')
    f.adicionarGrupo()
    f.itens.value[1]!.destino = 1
    f.removerGrupo(0)

    expect(f.itens.value.map((i) => i.destino)).toEqual([IGNORADO, 0])
  })

  it('rascunho: serializar → restaurar devolve o mesmo estado', () => {
    const f = useRevisaoForm()
    f.preencher(extracao)
    f.trocarModo('item')
    const copia = f.serializar()

    const g = useRevisaoForm()
    expect(g.restaurar(copia)).toBe(true)
    expect(g.serializar()).toEqual(copia)
    expect(g.restaurar({ lixo: true })).toBe(false)
  })
})
