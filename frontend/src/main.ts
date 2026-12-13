/**
 * O QUE É: ponto de entrada da SPA: cria o app Vue e liga os plugins.
 * QUEM USA: index.html (<script type="module" src="/src/main.ts">).
 * CONCEITOS:
 *   - [Vue] createApp: cria a aplicação a partir do componente raiz.
 *   - [Vue] app.use: instala plugins (Pinia = estado global; Router = páginas por URL).
 * VEJA TAMBÉM: docs/frontend/ARQUITETURA.md.
 */
import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'
import { registrarAoPerderSessao } from './services/api/cliente'
import { useAuthStore } from './stores/auth'
import './assets/main.css'

const app = createApp(App)

app.use(createPinia())
app.use(router)

// Quando a API responder 401 (sessão expirou, usuário desativado), esquecemos o usuário e
// levamos ao login guardando onde ele estava. O cliente HTTP não conhece o router (Spec 13 RN-03).
registrarAoPerderSessao(() => {
  useAuthStore().limpar()
  const atual = router.currentRoute.value
  if (!atual.meta.publica) {
    void router.replace({ name: 'login', query: { redirect: atual.fullPath } })
  }
})

app.mount('#app')
