/**
 * PROVA: [Spec 13 RN-08] os schemas Zod espelham os FormRequests do Laravel: mesmos campos,
 *   mesmos limites de tamanho, mesmo formato (regex) e mesma obrigatoriedade.
 * COMO: o backend exporta as regras (`php artisan schemas:exportar` → regras-backend.json) e este
 *   teste lê o Zod "por dentro" (introspecção) e compara. O backend tem um teste que garante que o
 *   JSON está atualizado. Resultado: mudou um lado sem o outro, algum teste quebra.
 */
import { describe, expect, it } from 'vitest'
import { z, type ZodTypeAny } from 'zod'
import regras from '../regras-backend.json'
import { schemaFuncionario } from '../funcionario'
import { schemaTipoLancamento } from '../tipoLancamento'
import { schemaLancamento, schemaLinhaRateio, schemaMotivo } from '../lancamento'
import { schemaAprovacao, schemaItemIgnorado, schemaLancamentoRevisao } from '../revisao'
import { schemaAjuste } from '../ajuste'
import { schemaRecorrencia } from '../recorrencia'

type RegrasBackend = Record<string, string[]>

/** Tira refine/transform (ZodEffects) do caminho e devolve o objeto de verdade. */
function objetoDe(schema: ZodTypeAny): z.AnyZodObject {
  let atual = schema
  while (atual instanceof z.ZodEffects) {
    atual = atual.innerType()
  }
  return atual as z.AnyZodObject
}

/** Desembrulha nullable/optional/effects e diz se o campo aceita null. */
function desembrulhar(campo: ZodTypeAny): { base: ZodTypeAny; anulavel: boolean } {
  let atual = campo
  let anulavel = false
  for (;;) {
    if (atual instanceof z.ZodNullable || atual instanceof z.ZodOptional) {
      anulavel = true
      atual = atual.unwrap()
    } else if (atual instanceof z.ZodEffects) {
      atual = atual.innerType()
    } else {
      return { base: atual, anulavel }
    }
  }
}

function numeroDaRegra(lista: string[], nome: 'min' | 'max'): number | null {
  const regra = lista.find((r) => r.startsWith(`${nome}:`))
  return regra ? Number(regra.slice(nome.length + 1)) : null
}

/** "regex:/^\d+$/" → "^\d+$" (fonte da regex, sem os delimitadores do PHP). */
function regexDaRegra(lista: string[]): string | null {
  const regra = lista.find((r) => r.startsWith('regex:'))
  return regra ? regra.slice('regex:/'.length, regra.lastIndexOf('/')) : null
}

/**
 * Compara campo a campo e devolve a lista de diferenças (vazia = espelho perfeito).
 * `diferencasAceitas` lista campos que de propósito não são iguais, com o motivo.
 */
function diferencas(
  nome: string,
  schema: z.AnyZodObject,
  backend: RegrasBackend,
  diferencasAceitas: Record<string, string> = {},
): string[] {
  const erros: string[] = []
  const camposBackend = Object.keys(backend).filter(
    (c) => !c.includes('.') && !(c in diferencasAceitas),
  )
  const camposZod = Object.keys(schema.shape).filter((c) => !(c in diferencasAceitas))
  const faltamNoZod = camposBackend.filter((c) => !camposZod.includes(c))
  const sobramNoZod = camposZod.filter((c) => !camposBackend.includes(c))
  if (faltamNoZod.length) erros.push(`${nome}: faltam no Zod: ${faltamNoZod.join(', ')}`)
  if (sobramNoZod.length) erros.push(`${nome}: sobram no Zod: ${sobramNoZod.join(', ')}`)

  for (const campo of camposZod.filter((c) => camposBackend.includes(c))) {
    const regrasCampo = backend[campo] ?? []
    const { base, anulavel } = desembrulhar(schema.shape[campo] as ZodTypeAny)
    const rotulo = `${nome}.${campo}`

    // nullable no Laravel ↔ .nullable() no Zod; required ↔ não anulável.
    if (regrasCampo.includes('nullable') && !anulavel) erros.push(`${rotulo}: deveria aceitar null`)
    if (regrasCampo.includes('required') && anulavel)
      erros.push(`${rotulo}: é obrigatório no backend`)

    if (base instanceof z.ZodString) {
      const max = numeroDaRegra(regrasCampo, 'max')
      const min = numeroDaRegra(regrasCampo, 'min')
      if (max !== null && base.maxLength !== max)
        erros.push(`${rotulo}: max ${base.maxLength} ≠ ${max}`)
      if (min !== null && base.minLength !== min)
        erros.push(`${rotulo}: min ${base.minLength} ≠ ${min}`)
      const regex = regexDaRegra(regrasCampo)
      const checagem = base._def.checks.find((c) => c.kind === 'regex')
      const regexZod = checagem && 'regex' in checagem ? checagem.regex.source : null
      if (regex !== null && regexZod !== regex)
        erros.push(`${rotulo}: regex ${regexZod} ≠ ${regex}`)
    }
    if (regrasCampo.includes('integer') && !(base instanceof z.ZodNumber)) {
      erros.push(`${rotulo}: deveria ser número`)
    }
    if (regrasCampo.includes('boolean') && !(base instanceof z.ZodBoolean)) {
      erros.push(`${rotulo}: deveria ser booleano`)
    }
  }
  return erros
}

describe('schemas Zod espelham os FormRequests (Spec 13 RN-08)', () => {
  it('funcionario ↔ SalvarFuncionarioRequest', () => {
    expect(diferencas('funcionario', objetoDe(schemaFuncionario), regras.funcionario)).toEqual([])
  })

  it('tipoLancamento ↔ SalvarTipoLancamentoRequest', () => {
    expect(
      diferencas('tipoLancamento', objetoDe(schemaTipoLancamento), regras.tipoLancamento),
    ).toEqual([])
  })

  it('lancamento ↔ SalvarLancamentoRequest', () => {
    const doFormulario = diferencas('lancamento', objetoDe(schemaLancamento), regras.lancamento, {
      valor:
        'no formulário é Centavos (inteiro, I5); paraApi() converte para o texto que o backend valida',
      idempotency_key: 'não é campo do formulário; paraApi() acrescenta quando preciso',
      rateios: 'lista de linhas; as regras de cada linha são comparadas abaixo',
    })
    expect(doFormulario).toEqual([])
    // As regras "rateios.*.campo" do backend ↔ schemaLinhaRateio.
    const linhas: RegrasBackend = {}
    for (const [chave, lista] of Object.entries(regras.lancamento)) {
      if (chave.startsWith('rateios.*.')) linhas[chave.replace('rateios.*.', '')] = lista
    }
    expect(diferencas('lancamento.rateios[]', schemaLinhaRateio, linhas)).toEqual([])
  })

  it('motivo ↔ MotivoRequest', () => {
    expect(diferencas('motivo', schemaMotivo, regras.motivo)).toEqual([])
  })

  it('aprovação da revisão ↔ AprovarDocumentoRequest', () => {
    /** Regras "prefixo.*.campo" do backend → { campo: regras }. */
    const doPrefixo = (prefixo: string): RegrasBackend => {
      const saida: RegrasBackend = {}
      for (const [chave, lista] of Object.entries(regras.aprovarDocumento)) {
        const resto = chave.slice(prefixo.length)
        if (chave.startsWith(prefixo) && !resto.includes('.')) saida[resto] = lista
      }
      return saida
    }
    expect(
      diferencas('aprovarDocumento', objetoDe(schemaAprovacao), regras.aprovarDocumento, {
        version: 'não é campo do formulário; paraApiAprovacao() acrescenta a version da tela',
      }),
    ).toEqual([])
    expect(
      diferencas(
        'aprovarDocumento.lancamentos[]',
        schemaLancamentoRevisao,
        doPrefixo('lancamentos.*.'),
        {
          valor: 'no formulário é Centavos (inteiro, I5); paraApiAprovacao() converte para texto',
          rateios: 'mesmas regras de linha do lançamento (schemaLinhaRateio, comparado acima)',
          itens_indices: 'opcional no backend (sometimes); o formulário sempre manda a lista',
        },
      ),
    ).toEqual([])
    expect(
      diferencas('aprovarDocumento.ignorados[]', schemaItemIgnorado, doPrefixo('ignorados.*.')),
    ).toEqual([])
  })

  it('ajuste ↔ AjustarLancamentoRequest', () => {
    expect(
      diferencas('ajuste', schemaAjuste, regras.ajuste, {
        valor_final: 'no formulário é Centavos (inteiro, I5); paraApiAjuste() converte para texto',
        rateios: 'a tela não troca o rateio: o backend copia o do original (Spec 04 RN-14)',
      }),
    ).toEqual([])
  })

  it('recorrencia ↔ SalvarRecorrenciaRequest', () => {
    expect(
      diferencas('recorrencia', objetoDe(schemaRecorrencia), regras.recorrencia, {
        valor: 'no formulário é Centavos (inteiro, I5); paraApiRecorrencia() converte para texto',
      }),
    ).toEqual([])
  })
})
