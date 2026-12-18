/**
 * O QUE É: E2E da F3: comprovante primeiro → extração preenche o form → tipo + salvar;
 *   fila → conferir anexo; duplicata barrada; 409 quando outra aba alterou o documento.
 * POR QUE EXISTE: critério de aceite da F3 (PROMPT seção 14, Specs 05 e 08, ADR 11).
 * CONCEITOS:
 *   - O banco de desenvolvimento é compartilhado entre execuções: cada teste gera uma NF-e
 *     FICTÍCIA nova (chave de acesso com DV válido e número aleatório), senão o I6 a barraria.
 *   - O worker da fila (Horizon) processa de verdade: o teste espera o status mudar na tela.
 *   - Conferir o anexo não aprova o lançamento (continua rascunho).
 */
import { expect, test, type Locator, type Page } from '@playwright/test'
import { entrarComo, sufixo } from './apoio'

const CNPJ_FICTICIO = '31287465000107'

/** DV da chave de acesso (módulo 11, pesos 2 a 9 da direita para a esquerda). */
function dvChave(base43: string): string {
  let soma = 0
  let peso = 2
  for (let i = base43.length - 1; i >= 0; i--) {
    soma += Number(base43[i]) * peso
    peso = peso === 9 ? 2 : peso + 1
  }
  const resto = soma % 11
  return String(resto < 2 ? 0 : 11 - resto)
}

/** Dia civil em America/Sao_Paulo (o mesmo fuso de `dataNaoFutura`). UTC de noite já é o dia seguinte e a emissão vira aviso. */
function dataHojeSaoPaulo(): string {
  return new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Sao_Paulo',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())
}

function nfeFicticia(id: string): { xml: string; chave: string } {
  const data = dataHojeSaoPaulo()
  const aamm = `${data.slice(2, 4)}${data.slice(5, 7)}`
  const numero = String(Math.floor(Math.random() * 999_999_999)).padStart(9, '0')
  const codigo = String(Math.floor(Math.random() * 99_999_999)).padStart(8, '0')
  const base = `35${aamm}${CNPJ_FICTICIO}55001${numero}1${codigo}`
  const chave = base + dvChave(base)
  const xml = `<?xml version="1.0" encoding="UTF-8"?>
<!-- NF-e FICTÍCIA de teste E2E ${id} -->
<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe${chave}" versao="4.00">
<ide><cUF>35</cUF><mod>55</mod><serie>1</serie><nNF>${Number(numero)}</nNF><dhEmi>${data}T10:00:00-03:00</dhEmi><tpAmb>1</tpAmb></ide>
<emit><CNPJ>${CNPJ_FICTICIO}</CNPJ><xNome>Papelaria Ficticia ${id}</xNome></emit>
<det nItem="1"><prod><xProd>Caderno ${id}</xProd><qCom>2.0000</qCom><vUnCom>25.00</vUnCom><vProd>50.00</vProd></prod></det>
<total><ICMSTot><vProd>50.00</vProd><vFrete>0.00</vFrete><vDesc>0.00</vDesc><vNF>50.00</vNF></ICMSTot></total>
</infNFe></NFe></nfeProc>`
  return { xml, chave }
}

async function abrirNovoCusto(page: Page, item = 'Cartão de crédito') {
  await page.getByRole('link', { name: 'Itens' }).click()
  await page.getByRole('link', { name: `Adicionar custo de ${item}` }).click()
  await expect(page.getByRole('heading', { name: 'Novo custo' })).toBeVisible()
  await page.getByRole('combobox', { name: 'Tipo de custo', exact: true }).selectOption({ index: 1 })
  await expect(page.getByRole('heading', { name: 'Comprovantes' })).toBeVisible()
}

async function salvarRascunho(page: Page) {
  await page.getByRole('button', { name: 'Salvar rascunho' }).click()
  await expect(page.getByText('Rascunho salvo.')).toBeVisible()
}

async function anexarXml(page: Page, nome: string, xml: string) {
  await page.getByTestId('seletor-arquivos').setInputFiles({
    name: nome,
    mimeType: 'text/xml',
    buffer: Buffer.from(xml, 'utf-8'),
  })
}

/** Extração suja o formulário; o guard de “alterações não salvas” precisa ser aceito. */
async function abrirRevisaoDoAnexo(page: Page, linha: Locator) {
  page.once('dialog', (d) => void d.accept())
  await linha.getByRole('link', { name: 'Revisar' }).click()
  await expect(page.getByRole('heading', { name: 'Revisão do documento' })).toBeVisible()
}

test('XML de NF-e: rascunho → anexo → conferência; lançamento segue rascunho; reenvio é barrado', async ({
  page,
}) => {
  const id = sufixo()
  const { xml } = nfeFicticia(id)
  await entrarComo(page, 'revisor')

  await abrirNovoCusto(page)
  await anexarXml(page, `nota-${id}.xml`, xml)
  const linha = page.getByRole('listitem').filter({ hasText: `nota-${id}.xml` })
  await expect(linha.getByText('Aguardando revisão').first()).toBeVisible({ timeout: 30_000 })
  await expect(page.getByRole('textbox', { name: 'Valor', exact: true })).toHaveValue(/50,00/)
  await expect(page.getByRole('textbox', { name: 'Descrição', exact: true })).not.toHaveValue('')
  await salvarRascunho(page)

  await abrirRevisaoDoAnexo(page, linha)
  await expect(page.getByText('só leitura nesta tela')).toBeVisible()
  await expect(page.getByLabel('Valor total (R$)')).toHaveValue('50,00')
  await expect(page.getByLabel('CNPJ do emitente')).toHaveValue(CNPJ_FICTICIO)
  await expect(page.getByText('confiança alta').first()).toBeVisible()
  await expect(page.getByText('não tem imagem para mostrar')).toBeVisible()
  await expect(page.getByRole('combobox', { name: 'Tipo', exact: true })).toHaveCount(0)

  await page.getByRole('button', { name: 'Conferir anexo' }).click()
  await expect(page.getByText('Comprovante conferido. O lançamento continua rascunho')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Documentos' })).toBeVisible()

  await page.getByRole('link', { name: 'Itens' }).click()
  await page.getByRole('link', { name: 'Cartão de crédito', exact: true }).click()
  await page.getByRole('link', { name: 'Custos' }).click()
  await page.getByLabel('Buscar na descrição').fill(`Ficticia ${id}`)
  const lancamento = page.getByRole('row', { name: new RegExp(`Papelaria Ficticia ${id}`) })
  await expect(lancamento.getByText('Rascunho')).toBeVisible()
  await expect(lancamento.getByText('Formulário')).toBeVisible()

  await page.getByRole('link', { name: new RegExp(`Editar Papelaria Ficticia ${id}`) }).click()
  await anexarXml(page, `de-novo-${id}.xml`, xml)
  await expect(page.getByText('Este arquivo já foi enviado.')).toBeVisible()
  await expect(page.getByRole('link', { name: 'Ver o documento já enviado' })).toBeVisible()
})

test('409: outra aba salvou o rascunho → aviso, recarregar e restaurar o que foi digitado', async ({
  browser,
}) => {
  const id = sufixo()
  const { xml } = nfeFicticia(`${id}b`)
  const aba1 = await (await browser.newContext()).newPage()
  await entrarComo(aba1, 'revisor')
  await abrirNovoCusto(aba1)
  await anexarXml(aba1, `conflito-${id}.xml`, xml)
  const linha = aba1.getByRole('listitem').filter({ hasText: `conflito-${id}.xml` })
  await expect(linha.getByText('Aguardando revisão').first()).toBeVisible({ timeout: 30_000 })
  await abrirRevisaoDoAnexo(aba1, linha)
  await expect(aba1.getByLabel('Valor total (R$)')).toHaveValue('50,00')
  const url = aba1.url()

  // Aba 2 (admin) abre a mesma revisão, assume e salva um rascunho → version muda.
  const aba2 = await (await browser.newContext()).newPage()
  await entrarComo(aba2, 'admin')
  await aba2.goto(url)
  await aba2.getByRole('button', { name: 'Assumir a revisão' }).click()
  await aba2.getByRole('button', { name: 'Salvar rascunho' }).click()
  await expect(aba2.getByText('Rascunho salvo.')).toBeVisible()

  // Aba 1 digita e tenta salvar com a version antiga → 409.
  await aba1.getByLabel('Número').fill('999')
  await aba1.getByRole('button', { name: 'Salvar rascunho' }).click()
  await expect(aba1.getByRole('dialog', { name: 'Documento alterado' })).toContainText('alterou este documento')
  await aba1.getByRole('button', { name: 'Recarregar' }).click()
  await aba1.getByRole('button', { name: 'Restaurar o que eu digitei' }).click()
  await expect(aba1.getByLabel('Número')).toHaveValue('999')
  await aba1.getByRole('button', { name: 'Salvar rascunho' }).click()
  await expect(aba1.getByText('Rascunho salvo.')).toBeVisible()
})

/** PDF mínimo com camada de texto (mesma técnica de backend/tests/Support/PdfSintetico.php). */
function pdfSintetico(linhas: string[]): Buffer {
  let conteudo = 'BT\n/F1 11 Tf\n50 800 Td\n16 TL\n'
  for (const l of linhas) conteudo += `(${l.replace(/[\\()]/g, (c) => `\\${c}`)}) Tj T*\n`
  conteudo += 'ET\n'
  const objetos = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
    `<< /Length ${conteudo.length} >>\nstream\n${conteudo}endstream`,
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
  ]
  let pdf = '%PDF-1.4\n'
  const posicoes: number[] = []
  objetos.forEach((o, i) => {
    posicoes.push(pdf.length)
    pdf += `${i + 1} 0 obj\n${o}\nendobj\n`
  })
  const xref = pdf.length
  pdf += `xref\n0 ${objetos.length + 1}\n0000000000 65535 f \n`
  for (const p of posicoes) pdf += `${String(p).padStart(10, '0')} 00000 n \n`
  pdf += `trailer\n<< /Size ${objetos.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`
  return Buffer.from(pdf, 'latin1')
}

test('PDF com texto: página desenhada no visualizador e destaque do campo em foco', async ({ page }) => {
  const id = sufixo()
  const { chave } = nfeFicticia(`${id}c`)
  await entrarComo(page, 'revisor')
  await abrirNovoCusto(page)
  await page.getByTestId('seletor-arquivos').setInputFiles({
    name: `danfe-${id}.pdf`,
    mimeType: 'application/pdf',
    buffer: pdfSintetico([
      `PAPELARIA FICTICIA ${id}`,
      `CNPJ: 31.287.465/0001-07`,
      'CHAVE DE ACESSO',
      chave.replace(/(\d{4})(?=\d)/g, '$1 '),
      'VALOR TOTAL DA NOTA: 42,50',
    ]),
  })
  const linha = page.getByRole('listitem').filter({ hasText: `danfe-${id}.pdf` })
  await expect(linha.getByText('Aguardando revisão').first()).toBeVisible({ timeout: 30_000 })
  await abrirRevisaoDoAnexo(page, linha)

  await expect(page.getByLabel('Valor total (R$)')).toHaveValue('42,50')
  await expect(page.getByText('Texto do PDF').first()).toBeVisible()
  // A página vem por URL assinada e é desenhada no canvas (largura > 0 depois de carregar).
  const canvas = page.getByRole('img', { name: new RegExp(`Página 1 de danfe-${id}`) })
  await expect.poll(() => canvas.evaluate((c) => (c as HTMLCanvasElement).width)).toBeGreaterThan(0)
  // Focar o total destaca o retângulo dele no documento.
  await page.getByLabel('Valor total (R$)').focus()
  await expect(page.locator('rect[data-campo="valor_total"]')).toHaveClass(/fill-blue-500/)
})
