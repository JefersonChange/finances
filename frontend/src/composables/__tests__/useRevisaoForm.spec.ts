/**
 * PROVA: conferência do anexo monta só campos fiscais; sem tipo nem lançamentos (ADR 11).
 */
import { describe, expect, it } from 'vitest'
import { useRevisaoForm } from '../useRevisaoForm'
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
  ],
  avisos: [],
  estrategias: [],
}

describe('useRevisaoForm', () => {
  it('preenche o cabeçalho a partir da extração e monta o corpo sem lançamentos', () => {
    const f = useRevisaoForm()
    f.preencher(extracao)
    expect(f.montar(4)).toEqual({
      version: 4,
      campos: expect.objectContaining({
        valor_total: '95.00',
        emitente_nome: 'Papelaria Exemplo',
        data_emissao: '2026-11-10',
      }),
    })
    expect(f.montar(4)).not.toHaveProperty('lancamentos')
    expect(f.itens.value).toHaveLength(1)
  })

  it('sem valor total não envia', () => {
    const f = useRevisaoForm()
    f.preencher(extracao)
    f.cabecalho.valor_total = null
    expect(f.montar(1)).toBeNull()
    expect(f.erros.value['campos.valor_total']).toBeTruthy()
  })

  it('rascunho volta igual', () => {
    const f = useRevisaoForm()
    f.preencher(extracao)
    const copia = f.serializar()
    f.cabecalho.numero = 'x'
    expect(f.restaurar(copia)).toBe(true)
    expect(f.cabecalho.numero).toBe('4521')
  })
})
