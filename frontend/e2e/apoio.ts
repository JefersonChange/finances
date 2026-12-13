/**
 * O QUE É: funções de apoio dos testes E2E (login e sufixo único).
 * POR QUE EXISTE: os E2E rodam no banco de desenvolvimento compartilhado; cada execução cria
 *   registros com nomes únicos para não colidir com a anterior.
 */
import { expect, type Page } from '@playwright/test'

export const SENHA_DEV = 'senha-dev-123'

export async function entrarComo(page: Page, papel: 'admin' | 'revisor' | 'consulta'): Promise<void> {
  await page.goto('/login')
  await page.getByLabel('E-mail').fill(`${papel}@finances.local`)
  await page.getByLabel('Senha').fill(SENHA_DEV)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page.getByRole('button', { name: 'Sair' })).toBeVisible()
}

/** Sufixo curto e único por execução (ex.: "k3f9a"). */
export function sufixo(): string {
  return Date.now().toString(36).slice(-5)
}
