/**
 * O QUE É: configuração do Vite (servidor de desenvolvimento e build).
 * CONCEITOS:
 *   - Proxy: o navegador só fala com o Vite (5173). Pedidos para /api e /sanctum são repassados
 *     ao Laravel. Para o navegador, front e API têm a MESMA origem: sem CORS e com o cookie de
 *     sessão funcionando sem configuração extra (Spec 13 seção 7, ADR 8).
 *   - VITE_API_PROXY: no docker-compose aponta para http://backend:8000; fora dele, localhost:8000.
 */
import { fileURLToPath, URL } from 'node:url'
import process from 'node:process'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'
import tailwindcss from '@tailwindcss/vite'

const destinoApi = process.env.VITE_API_PROXY ?? 'http://localhost:8000'

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue(), vueDevTools(), tailwindcss()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    proxy: {
      // changeOrigin: false (padrão) mantém o Host "localhost:5173": o Sanctum reconhece a SPA
      // pela lista SANCTUM_STATEFUL_DOMAINS e liga a sessão por cookie.
      '/api': { target: destinoApi },
      '/sanctum': { target: destinoApi },
    },
  },
  preview: {
    proxy: {
      '/api': { target: destinoApi },
      '/sanctum': { target: destinoApi },
    },
  },
})
