/**
 * O QUE É: regras de lint do frontend (ESLint flat config + Oxlint).
 * POR QUE EXISTE: [Spec 13 RN-07/Spec 14 RN-07] pegar erros e quebras de arquitetura antes do
 *   code review. As regras próprias do projeto estão nos blocos "app/...".
 * ATENÇÃO (flat config): quando dois blocos configuram a MESMA regra para o mesmo arquivo,
 *   vale o último (não soma). Por isso o bloco dos componentes base vem depois do bloco do axios
 *   e repete a proibição do axios.
 */
import { globalIgnores } from 'eslint/config'
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'
import pluginVue from 'eslint-plugin-vue'
import pluginPlaywright from 'eslint-plugin-playwright'
import pluginVitest from '@vitest/eslint-plugin'
import pluginOxlint from 'eslint-plugin-oxlint'
import skipFormatting from 'eslint-config-prettier/flat'

const mensagemAxios = 'Use as funções de src/services/api (Spec 13 RN-03).'
const mensagemBase = 'Componente base não importa store, service nem HTTP (Spec 13 RN-02).'

export default defineConfigWithVueTs(
  {
    name: 'app/files-to-lint',
    files: ['**/*.{vue,ts,mts,tsx}'],
  },

  globalIgnores(['**/dist/**', '**/dist-ssr/**', '**/coverage/**']),

  ...pluginVue.configs['flat/recommended'],
  vueTsConfigs.recommended,

  {
    ...pluginPlaywright.configs['flat/recommended'],
    files: ['e2e/**/*.{test,spec}.{js,ts,jsx,tsx}'],
  },

  {
    ...pluginVitest.configs.recommended,
    files: ['src/**/__tests__/*'],
  },

  // [Spec 13 RN-03] Só src/services/api fala HTTP. O resto pergunta "qual o status?" por
  // services/api/erros.ts. Os testes simulam erros HTTP com services/api/__tests__/erroHttp.ts.
  {
    name: 'app/http-so-em-services',
    files: ['src/**/*.{vue,ts}'],
    ignores: ['src/services/api/**'],
    rules: {
      'no-restricted-imports': ['error', { paths: [{ name: 'axios', message: mensagemAxios }] }],
    },
  },

  // [Spec 13 RN-02] Componentes base são "burros": recebem tudo por props/model/slots.
  // Se um deles importar store, service ou HTTP, deixa de ser reutilizável e testável sozinho.
  {
    name: 'app/componentes-base-sem-estado-global',
    files: ['src/components/base/**/*.{vue,ts}'],
    ignores: ['src/components/base/__tests__/**'],
    rules: {
      'no-restricted-imports': [
        'error',
        {
          paths: [
            { name: 'axios', message: mensagemBase },
            { name: 'pinia', message: mensagemBase },
          ],
          patterns: [{ group: ['@/stores/*', '@/services/**'], message: mensagemBase }],
        },
      ],
    },
  },

  ...pluginOxlint.buildFromOxlintConfigFile('.oxlintrc.json'),

  skipFormatting,
)
