/**
 * O QUE É: E2E do CRUD de domínio no navegador: tipo → item → custo e retorno → aprovar.
 * POR QUE EXISTE: critério de pronto da fase FI ("fluxo CRUD completo no navegador") e Specs 02,
 *   03 e 04. Prova também que o revisor não vê o botão de cadastrar item e que item inativo não
 *   aceita lançamento novo (Spec 04 RN-08).
 * PRÉ-REQUISITO: API no ar com o seed de desenvolvimento (`make up` + `make seed`).
 */
import { expect, test, type Page } from '@playwright/test'
import { entrarComo, sufixo } from './apoio'

async function abrirItens(page: Page): Promise<void> {
  await page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Itens' }).click()
  await expect(page.getByRole('heading', { name: 'Itens', exact: true })).toBeVisible()
}

async function cadastrarItem(page: Page, nome: string, ativo = true): Promise<void> {
  await abrirItens(page)
  await page.getByRole('link', { name: 'Novo item' }).click()
  // Espera o formulário: a lista (guardada no KeepAlive) também tem um campo "Nome".
  await expect(page.getByRole('heading', { name: 'Novo item' })).toBeVisible()
  await page.getByRole('textbox', { name: 'Nome', exact: true }).fill(nome)
  await page.getByLabel('Descrição').fill('Criado pelo teste E2E')
  if (!ativo) await page.getByLabel('Ativo (aceita lançamentos novos)').uncheck()
  await page.getByRole('button', { name: 'Salvar' }).click()
  await expect(page.getByText('Item cadastrado.')).toBeVisible({ timeout: 15_000 })
  await page.waitForURL(/\/itens\/\d+$/)
}

test('admin cria tipo e item, lança custo e retorno, e aprova', async ({ page }) => {
  const id = sufixo()
  await entrarComo(page, 'admin')

  // ---- Tipos (Spec 03): um de custo e um de retorno ----
  for (const [aba, rotuloAba, nome] of [
    ['custo', 'Custo', `Mensalidade ${id}`],
    ['retorno', 'Retorno', `Reembolso ${id}`],
  ] as const) {
    await page.getByRole('link', { name: 'Tipos de lançamento' }).click()
    await page.getByRole('tab', { name: rotuloAba }).click()
    await page.getByRole('button', { name: `Novo tipo de ${aba}` }).click()
    const modal = page.getByRole('dialog', { name: `Novo tipo de ${aba}` })
    await modal.getByLabel('Nome').fill(nome)
    await modal.getByRole('button', { name: 'Salvar' }).click()
    // A tabela (e não o aviso, que pode estar repetido na tela) confirma o cadastro.
    await expect(page.getByRole('cell', { name: nome, exact: true })).toBeVisible()
  }

  // ---- Item (Spec 02) ----
  const item = `Curso de inglês ${id}`
  await cadastrarItem(page, item)

  // ---- Custo do item (Spec 04): o cabeçalho mostra o item; não há rateio ----
  await abrirItens(page)
  await page.getByRole('link', { name: `Adicionar custo de ${item}` }).click()
  await expect(page.getByRole('heading', { name: 'Novo custo' })).toBeVisible()
  await expect(page.getByText(item)).toBeVisible()
  await page.getByRole('combobox', { name: 'Tipo de custo', exact: true }).selectOption({ label: `Mensalidade ${id}` })
  await page.getByRole('textbox', { name: 'Descrição', exact: true }).fill(`Mensalidade de dezembro ${id}`)
  await page.getByRole('textbox', { name: 'Valor', exact: true }).fill('450,00')
  await page.getByRole('button', { name: 'Salvar e aprovar' }).click()
  await expect(page.getByText('Lançamento salvo e aprovado.')).toBeVisible()

  // Na lista, filtrando pela descrição, aparece como Aprovado.
  await page.getByLabel('Buscar na descrição').fill(`dezembro ${id}`)
  const linha = page.getByRole('row', { name: new RegExp(`Mensalidade de dezembro ${id}`) })
  await expect(linha.getByText('Aprovado')).toBeVisible()
  await expect(page).toHaveURL(/q=dezembro/)

  // ---- Retorno do MESMO item (Spec 02 RN-03) ----
  await page.getByRole('link', { name: 'Ver retornos' }).click()
  await page.getByRole('link', { name: 'Novo retorno' }).click()
  await expect(page.getByRole('heading', { name: 'Novo retorno' })).toBeVisible()
  await page.getByRole('combobox', { name: 'Tipo de retorno', exact: true }).selectOption({ label: `Reembolso ${id}` })
  await page.getByRole('textbox', { name: 'Descrição', exact: true }).fill(`Reembolso da empresa ${id}`)
  await page.getByRole('textbox', { name: 'Valor', exact: true }).fill('225,00')
  await page.getByRole('button', { name: 'Salvar e aprovar' }).click()
  await expect(page.getByText('Lançamento salvo e aprovado.')).toBeVisible()
  // O aviso sai antes de a tela voltar para a lista: espera a lista antes de navegar de novo.
  await expect(page.getByRole('heading', { name: `Retornos · ${item}` })).toBeVisible()

  // ---- Detalhe do item: a linha do tempo mostra o valor INTEIRO de cada lançamento ----
  await abrirItens(page)
  await page.getByRole('searchbox', { name: 'Nome', exact: true }).fill(item)
  await page.getByRole('link', { name: item, exact: true }).click()
  await expect(page.getByRole('row', { name: new RegExp(`Mensalidade de dezembro ${id}`) })).toContainText('450,00')
  await expect(page.getByRole('row', { name: new RegExp(`Reembolso da empresa ${id}`) })).toContainText('225,00')
})

test('revisor não cadastra item e salva um rascunho no item do seed', async ({ page }) => {
  const id = sufixo()
  await entrarComo(page, 'revisor')

  // O revisor não cadastra item: o botão não aparece (e o backend daria 403).
  await abrirItens(page)
  await expect(page.getByRole('link', { name: 'Novo item' })).toHaveCount(0)

  await page.getByRole('link', { name: 'Adicionar custo de Cartão de crédito' }).click()
  await expect(page.getByRole('heading', { name: 'Novo custo' })).toBeVisible()
  await page.getByRole('combobox', { name: 'Tipo de custo', exact: true }).selectOption({ index: 1 })
  await page.getByRole('textbox', { name: 'Descrição', exact: true }).fill(`Rascunho ${id}`)
  await page.getByRole('textbox', { name: 'Valor', exact: true }).fill('50')
  await page.getByRole('button', { name: 'Salvar rascunho' }).click()
  await expect(page.getByText('Rascunho salvo.')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Editar custo' })).toBeVisible()
})

test('item inativo não aceita custo novo (Spec 04 RN-08)', async ({ page }) => {
  const id = sufixo()
  await entrarComo(page, 'admin')
  await cadastrarItem(page, `Carro antigo ${id}`, false)

  await page.getByRole('link', { name: 'Custos', exact: true }).click()
  await page.getByRole('link', { name: 'Novo custo' }).click()
  await expect(page.getByRole('alert')).toContainText('Este item está inativo e não aceita lançamentos novos.')
})
