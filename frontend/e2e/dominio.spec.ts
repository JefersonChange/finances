/**
 * O QUE É: E2E do CRUD da F2 no navegador: tipo → funcionários → lançamento com rateio → aprovar.
 * POR QUE EXISTE: critério de pronto da F2 ("fluxo CRUD completo no navegador") e Specs 02, 03, 04.
 *   Prova também que o revisor não vê o botão de cadastrar funcionário e que o "rateio soma 100"
 *   é exigido para aprovar.
 * PRÉ-REQUISITO: API no ar com o seed de desenvolvimento (`make up` + `make seed`).
 */
import { expect, test } from '@playwright/test'
import { cpfFicticio, entrarComo, sufixo } from './apoio'

test('admin cria tipo, dois funcionários e um lançamento com rateio, e aprova', async ({ page }) => {
  const id = sufixo()
  await entrarComo(page, 'admin')

  // ---- Tipo (Spec 03): aba Gasto, modal ----
  await page.getByRole('link', { name: 'Tipos de lançamento' }).click()
  await page.getByRole('button', { name: 'Novo tipo de gasto' }).click()
  const modal = page.getByRole('dialog', { name: 'Novo tipo de gasto' })
  await modal.getByLabel('Nome').fill(`Mentoria ${id}`)
  await modal.getByRole('button', { name: 'Salvar' }).click()
  await expect(page.getByText('Tipo criado.')).toBeVisible()
  await expect(page.getByRole('cell', { name: `Mentoria ${id}`, exact: true })).toBeVisible()

  // ---- Funcionários (Spec 02) ----
  for (const nome of [`Elisa Teste ${id}`, `Fabio Teste ${id}`]) {
    await page.getByRole('link', { name: 'Funcionários' }).click()
    await page.getByRole('link', { name: 'Novo funcionário' }).click()
    // Espera o formulário: a lista (guardada no KeepAlive) também tem campos "Nome" e "Cargo".
    await expect(page.getByRole('heading', { name: 'Novo funcionário' })).toBeVisible()
    await page.getByLabel('Nome completo').fill(nome)
    await page.getByRole('textbox', { name: 'CPF', exact: true }).fill(cpfFicticio())
    await page.getByRole('textbox', { name: 'Cargo', exact: true }).fill('Analista')
    await page.getByLabel('Admissão').fill('2025-01-15')
    await page.getByRole('button', { name: 'Salvar' }).click()
    await expect(page.getByRole('heading', { name: nome })).toBeVisible()
  }

  // ---- Lançamento (Spec 04) com rateio ----
  await page.getByRole('link', { name: 'Lançamentos' }).click()
  await page.getByRole('link', { name: 'Novo lançamento' }).click()
  // Espera o formulário: a lista tem filtros "Tipo" e "Buscar na descrição".
  await expect(page.getByRole('heading', { name: 'Novo lançamento' })).toBeVisible()
  await page.getByRole('combobox', { name: 'Tipo', exact: true }).selectOption({ label: `Mentoria ${id}` })
  await page.getByRole('textbox', { name: 'Descrição', exact: true }).fill(`Mentoria trimestral ${id}`)
  await page.getByLabel('Valor').fill('1.000,00')
  await page.getByLabel('Competência').fill('2026-12-01')

  await page.getByRole('button', { name: 'Adicionar funcionário' }).click()
  await page.getByRole('button', { name: 'Adicionar funcionário' }).click()
  await page.getByLabel('Funcionário da linha 1').selectOption({ label: `Elisa Teste ${id}` })
  await page.getByLabel('Funcionário da linha 2').selectOption({ label: `Fabio Teste ${id}` })

  // Soma 70% → aviso; "Dividir igualmente" → 100%.
  await page.getByLabel('Percentual da linha 1').fill('40')
  await page.getByLabel('Percentual da linha 2').fill('30')
  await expect(page.getByText('A soma do rateio está em 70,00%')).toBeVisible()
  await page.getByRole('button', { name: 'Dividir igualmente' }).click()
  await expect(page.getByTestId('soma-rateio')).toContainText('100,00%')
  // Prévia em R$ de cada parte (mesma regra da view partes_rateio).
  await expect(page.getByLabel('Valor da parte').first()).toContainText('500,00')

  await page.getByRole('button', { name: 'Salvar e aprovar' }).click()
  await expect(page.getByText('Lançamento salvo e aprovado.')).toBeVisible()

  // Na lista, filtrando pela descrição, aparece como Aprovado.
  await page.getByLabel('Buscar na descrição').fill(`trimestral ${id}`)
  const linha = page.getByRole('row', { name: new RegExp(`Mentoria trimestral ${id}`) })
  await expect(linha.getByText('Aprovado')).toBeVisible()
  await expect(page).toHaveURL(new RegExp(`q=trimestral`))

  // Na linha do tempo da Elisa, a parte dela (50%) aparece.
  await page.getByRole('link', { name: 'Funcionários' }).click()
  await page.getByRole('searchbox', { name: 'Nome', exact: true }).fill(`Elisa Teste ${id}`)
  await page.getByRole('link', { name: `Elisa Teste ${id}`, exact: true }).click()
  await expect(page.getByRole('row', { name: new RegExp(`Mentoria trimestral ${id}`) })).toContainText('500,00')
})

test('rascunho sem rateio somando 100 não é aprovado (mensagem do backend)', async ({ page }) => {
  const id = sufixo()
  await entrarComo(page, 'revisor')

  // O revisor não cadastra funcionário: o botão não aparece (e o backend daria 403).
  await page.getByRole('link', { name: 'Funcionários' }).click()
  await expect(page.getByRole('heading', { name: 'Funcionários' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Novo funcionário' })).toHaveCount(0)

  await page.getByRole('link', { name: 'Lançamentos' }).click()
  await page.getByRole('link', { name: 'Novo lançamento' }).click()
  // Espera o formulário: a lista tem filtros "Tipo" e "Buscar na descrição".
  await expect(page.getByRole('heading', { name: 'Novo lançamento' })).toBeVisible()
  await page.getByRole('combobox', { name: 'Tipo', exact: true }).selectOption({ index: 1 })
  await page.getByRole('textbox', { name: 'Descrição', exact: true }).fill(`Sem rateio ${id}`)
  await page.getByLabel('Valor').fill('50')
  await page.getByRole('button', { name: 'Salvar rascunho' }).click()
  await expect(page.getByText('Rascunho salvo.')).toBeVisible()

  await page.getByLabel('Buscar na descrição').fill(`Sem rateio ${id}`)
  await page.getByRole('button', { name: `Aprovar Sem rateio ${id}` }).click()
  await expect(page.getByRole('alert').or(page.locator('[aria-live="polite"]')).getByText(/rateio/i).first()).toBeVisible()
  await expect(page.getByRole('row', { name: new RegExp(`Sem rateio ${id}`) }).getByText('Rascunho')).toBeVisible()
})
