/**
 * O QUE É: funções de apoio dos testes E2E (login, CPF fictício, sufixo único).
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

/** Lista de custos do funcionário (Spec 04). */
export async function abrirListaCustos(page: Page, nomeFuncionario: string): Promise<void> {
  await page.getByRole('link', { name: 'Funcionários' }).click()
  const detalhe = page.getByRole('link', { name: nomeFuncionario, exact: true })
  await expect(detalhe).toBeVisible({ timeout: 15_000 })
  const href = await detalhe.getAttribute('href')
  if (!href?.match(/\/funcionarios\/\d+$/)) {
    throw new Error(`Link do funcionário inesperado: ${href ?? '(null)'}`)
  }
  await page.goto(`${href}/custos`)
  await expect(page.getByRole('heading', { name: new RegExp(`Custos · ${nomeFuncionario}`) })).toBeVisible({
    timeout: 15_000,
  })
}

/** CPF fictício aleatório com dígitos verificadores válidos (nunca um CPF real conhecido). */
export function cpfFicticio(): string {
  const d = Array.from({ length: 9 }, () => Math.floor(Math.random() * 10))
  for (const posicao of [9, 10]) {
    let soma = 0
    for (let i = 0; i < posicao; i++) soma += (d[i] ?? 0) * (posicao + 1 - i)
    const resto = (soma * 10) % 11
    d.push(resto === 10 ? 0 : resto)
  }
  return d.join('')
}
