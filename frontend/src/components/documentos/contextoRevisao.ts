/**
 * O QUE É: o "canal" entre os dois lados da revisão: o campo em foco (formulário) e o retângulo
 *   destacado (visualizador).
 * POR QUE EXISTE: [Spec 08 seção 8] focar um campo destaca onde ele está no documento; clicar no
 *   destaque foca o campo. Os dois componentes são irmãos distantes: passar props e eventos por
 *   todos os níveis do meio seria ruído.
 * QUEM USA: RevisaoView (provide), DocumentViewer e ExtractionField (inject).
 * CONCEITOS:
 *   - [Vue] provide/inject com InjectionKey tipada: o TypeScript sabe o formato do que é injetado
 *     e quem injeta sem ter um provider recebe erro claro (injetarContextoRevisao lança).
 */
import { inject, type InjectionKey, type Ref } from 'vue'
import type { BBox } from '@/types/documento'

export interface ContextoRevisao {
  /** Nome do campo em foco ("valor_total", "itens.0.valor_total"...). */
  campoAtivo: Ref<string | null>
  /** Retângulos conhecidos, por nome de campo (só campos com bbox entram). */
  retangulos: Ref<Record<string, BBox>>
  ativar: (campo: string | null) => void
  /** Foca o input do campo (clicar no destaque do visualizador). */
  focarCampo: (campo: string) => void
}

export const CHAVE_CONTEXTO_REVISAO: InjectionKey<ContextoRevisao> = Symbol('ContextoRevisao')

export function injetarContextoRevisao(): ContextoRevisao {
  const contexto = inject(CHAVE_CONTEXTO_REVISAO)
  if (!contexto) {
    throw new Error('ContextoRevisao não foi fornecido: use dentro da RevisaoView.')
  }
  return contexto
}
