/**
 * O QUE É: E2E do login (Spec 01 RN-01 e RN-02) no navegador de verdade.
 * POR QUE AQUI: é o único teste que passa pelo CSRF real (GET /sanctum/csrf-cookie → POST /login),
 *   que o Laravel desliga nos testes do backend.
 * PRÉ-REQUISITO: API no ar com o seed de desenvolvimento (`make up` + `make seed`).
 */
import { expect, test } from '@playwright/test'

import { SENHA_DEV } from './apoio'

test('entra, vê o próprio nome, recarrega a página continuando logado e sai', async ({ page }) => {
  await page.goto('/')
  await expect(page).toHaveURL(/\/login\?redirect=/)

  await page.getByLabel('E-mail').fill('admin@finances.local')
  await page.getByLabel('Senha').fill(SENHA_DEV)
  await page.getByRole('button', { name: 'Entrar' }).click()

  await expect(page.getByRole('heading', { name: 'Olá, Admin Dev' })).toBeVisible()

  // A sessão vive num cookie HttpOnly: recarregar não perde o login, e nenhum token fica no
  // localStorage (ADR 8). Só olhamos chaves com cara de credencial: em dev, o plugin de devtools
  // do Vue grava as próprias preferências lá.
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Olá, Admin Dev' })).toBeVisible()
  const chaves = await page.evaluate(() => Object.keys(window.localStorage))
  expect(chaves.filter((chave) => /token|sess|auth|xsrf|csrf/i.test(chave))).toEqual([])

  // O cookie de sessão não pode ser lido por JavaScript (HttpOnly).
  const cookieSessao = (await page.context().cookies()).find((c) => c.name.endsWith('-session'))
  expect(cookieSessao?.httpOnly).toBe(true)

  await page.getByRole('button', { name: 'Sair' }).click()
  await expect(page).toHaveURL(/\/login/)
})

test('senha errada mostra a mensagem no campo e-mail', async ({ page }) => {
  await page.goto('/login')
  await page.getByLabel('E-mail').fill('revisor@finances.local')
  await page.getByLabel('Senha').fill('senha-errada')
  await page.getByRole('button', { name: 'Entrar' }).click()

  await expect(page.getByText('E-mail ou senha incorretos.')).toBeVisible()
})
