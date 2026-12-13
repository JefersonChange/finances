// @vitest-environment node
/**
 * PROVA: [Spec 13 RN-02 e RN-03] as regras de camadas do ESLint realmente disparam.
 * POR QUE EXISTE: no flat config, um bloco pode sobrescrever outro sem aviso (aconteceu na F0).
 *   Este teste garante que a regra continua valendo se alguém mexer no eslint.config.ts.
 */
import { describe, expect, it } from 'vitest'
import { ESLint } from 'eslint'

const eslint = new ESLint({ cwd: process.cwd() })

async function regrasVioladas(codigo: string, caminho: string): Promise<string[]> {
  const [resultado] = await eslint.lintText(codigo, { filePath: caminho })
  return (resultado?.messages ?? []).map((m) => m.ruleId ?? '')
}

const componenteComStore = `<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
useAuthStore()
</script>
<template><span /></template>
`

describe('regras de arquitetura do lint', () => {
  it('RN-02: componente base que importa store quebra o lint', async () => {
    expect(
      await regrasVioladas(componenteComStore, 'src/components/base/BaseExemplo.vue'),
    ).toContain('no-restricted-imports')
  })

  it('RN-02: o mesmo import num layout é permitido', async () => {
    expect(await regrasVioladas(componenteComStore, 'src/layouts/ExemploLayout.vue')).not.toContain(
      'no-restricted-imports',
    )
  })

  it('RN-03: importar axios fora de services/api quebra o lint', async () => {
    const codigo = "import axios from 'axios'\nexport const x = axios\n"
    expect(await regrasVioladas(codigo, 'src/composables/useExemplo.ts')).toContain(
      'no-restricted-imports',
    )
    expect(await regrasVioladas(codigo, 'src/services/api/exemplo.ts')).not.toContain(
      'no-restricted-imports',
    )
  })
  it('RN-09/I5: parseFloat e toFixed quebram o lint nos arquivos de dinheiro', async () => {
    const comParseFloat = 'export const x = parseFloat("1.5")\n'
    const comToFixed = 'export const y = (1.5).toFixed(2)\n'
    expect(await regrasVioladas(comParseFloat, 'src/utils/dinheiro.ts')).toContain(
      'no-restricted-globals',
    )
    expect(await regrasVioladas(comToFixed, 'src/utils/dinheiro.ts')).toContain(
      'no-restricted-properties',
    )
    expect(await regrasVioladas(comParseFloat, 'src/utils/outro.ts')).not.toContain(
      'no-restricted-globals',
    )
  })
})
