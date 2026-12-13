/**
 * O QUE É: configuração dos testes ponta a ponta (E2E) com Playwright.
 * POR QUE EXISTE: prova os fluxos no navegador de verdade (Spec 01: login; Spec 08: fluxo do XML).
 * PRÉ-REQUISITO: a API precisa estar no ar com o seed de desenvolvimento (`make up` + `make seed`).
 *   O Playwright sobe só o Vite; o Vite repassa /api para a API (vite.config.ts).
 * VEJA TAMBÉM: e2e/, Makefile (alvo e2e), .github/workflows/ci.yml (job e2e).
 */
import process from 'node:process'
import { defineConfig, devices } from '@playwright/test'

export default defineConfig({
  testDir: './e2e',
  timeout: 30 * 1000,
  expect: { timeout: 5000 },
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  // Um worker: os testes compartilham o mesmo banco de desenvolvimento.
  workers: 1,
  reporter: process.env.CI ? 'github' : 'list',
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:5173',
    trace: 'on-first-retry',
    headless: true,
  },
  // [Decisão] Só Chromium: o objetivo do E2E aqui é provar os fluxos de negócio, não a
  // compatibilidade entre navegadores; três navegadores triplicariam o tempo do CI.
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  webServer: {
    command: 'npm run dev -- --port 5173 --strictPort',
    url: 'http://localhost:5173',
    reuseExistingServer: true,
    timeout: 60 * 1000,
  },
})
