/**
 * O QUE É: E2E da tela de Configurações MCP.
 * POR QUE EXISTE: critério da fase F6 (Spec 12 seção 8): o status aparece para todos, o passo a
 *   passo de conexão está na tela e as lacunas aparecem só para admin.
 * CONCEITOS:
 *   - O resultado de "Ligado"/"Desligado" depende do backend/.env da máquina (MCP_USUARIO_EMAIL e
 *     MCP_TOKEN_HASH), então o teste confere a ESTRUTURA da tela, não um estado fixo. Os estados
 *     ligado/desligado são provados no Vitest (ConfiguracoesMcpView.spec.ts) e no Pest.
 * PRÉ-REQUISITO: API no ar com o seed de desenvolvimento (`make up` + `make seed`).
 */
import { expect, test, type Page } from '@playwright/test'
import { entrarComo } from './apoio'

async function abrirConfiguracoesMcp(page: Page): Promise<void> {
  await page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Configurações MCP' }).click()
  await expect(page.getByRole('heading', { name: 'Configurações MCP' })).toBeVisible()
  await expect(page.getByText('Situação')).toBeVisible()
}

test('admin vê status, passo a passo e a tabela de lacunas', async ({ page }) => {
  await entrarComo(page, 'admin')
  await abrirConfiguracoesMcp(page)

  await expect(page.getByRole('heading', { name: 'Como conectar' })).toBeVisible()
  await expect(page.getByText('make mcp-token').first()).toBeVisible()
  await expect(page.getByText(/http:\/\/localhost:\d+\/mcp/)).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Lacunas' })).toBeVisible()
  await expect(page.getByRole('table', { name: 'Lacunas do MCP' })).toBeVisible()
})

test('consulta vê o status, mas não as lacunas', async ({ page }) => {
  await entrarComo(page, 'consulta')
  await abrirConfiguracoesMcp(page)

  await expect(page.getByRole('heading', { name: 'Como conectar' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Lacunas' })).toHaveCount(0)
})
