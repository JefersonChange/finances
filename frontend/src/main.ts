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
import { registrarAoErroGlobal, registrarAoPerderSessao } from './services/api/cliente'
import { useNotificacoesStore } from './stores/notificacoes'
import { vAutofocus } from './directives/autofocus'
import { vClickOutside } from './directives/clickOutside'
import { vShortcut } from './directives/shortcut'
import { useAuthStore } from './stores/auth'
import './assets/main.css'

const app = createApp(App)

app.use(createPinia())
app.use(router)

// [Vue] Diretivas customizadas registradas para o app todo: `v-autofocus` e `v-click-outside`
// podem ser usadas em qualquer template sem import.
app.directive('autofocus', vAutofocus)
app.directive('click-outside', vClickOutside)
app.directive('shortcut', vShortcut)

// [Spec 13 RN-06] 403, 5xx e rede fora: a mesma mensagem em qualquer tela.
registrarAoErroGlobal((tipo) => {
  const notificacoes = useNotificacoesStore()
  if (tipo === 'sem-permissao') {
    notificacoes.erro('Sem permissão para esta ação.')
  } else if (tipo === 'servidor') {
    notificacoes.erro('Erro no servidor. Tente de novo em instantes.')
  } else {
    notificacoes.erro('Sem conexão com o servidor. Verifique a rede e tente de novo.')
  }
})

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
