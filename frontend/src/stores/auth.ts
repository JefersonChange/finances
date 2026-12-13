/**
 * O QUE É: estado global "quem está logado".
 * POR QUE EXISTE: o menu, o cabeçalho e o guard do router precisam saber o usuário e o papel
 *   sem cada um chamar a API de novo.
 * QUEM USA: router/index.ts (guard), layouts/AppLayout.vue, views/LoginView.vue.
 * CONCEITOS:
 *   - [Vue] Pinia setup store: o store é uma função com ref/computed, igual a um composable,
 *     mas compartilhado pelo app inteiro (uma única instância).
 *   - [Vue] ref: valor reativo; quem lê `usuario.value` é atualizado quando ele muda.
 *   - [Vue] computed: valor derivado, recalculado só quando as dependências mudam.
 * VEJA TAMBÉM: services/api/auth.ts, docs/specs/01-autenticacao-e-papeis.md.
 */
import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import * as apiAuth from '@/services/api/auth'
import { statusHttp } from '@/services/api/erros'
import type { DadosLogin } from '@/schemas/login'
import type { Papel, Usuario } from '@/types/usuario'

export const useAuthStore = defineStore('auth', () => {
  const usuario = ref<Usuario | null>(null)
  /** Já perguntamos ao backend se existe sessão? Evita chamar /me a cada troca de rota. */
  const verificado = ref(false)

  const autenticado = computed(() => usuario.value !== null)

  /** Lê a sessão existente (ex.: usuário recarregou a página). 401 = ninguém logado, não é erro. */
  async function carregarSessao(): Promise<void> {
    try {
      usuario.value = await apiAuth.buscarUsuarioAtual()
    } catch (erro) {
      if (statusHttp(erro) !== 401) {
        throw erro
      }
      usuario.value = null
    } finally {
      verificado.value = true
    }
  }

  async function entrar(dados: DadosLogin): Promise<void> {
    usuario.value = await apiAuth.entrar(dados)
    verificado.value = true
  }

  async function sair(): Promise<void> {
    try {
      await apiAuth.sair()
    } finally {
      // Mesmo se a API falhar (ex.: sessão já tinha expirado), o front esquece o usuário.
      limpar()
    }
  }

  /** Chamado quando a API responde 401 (sessão perdida). */
  function limpar(): void {
    usuario.value = null
    verificado.value = true
  }

  function temPapel(...papeis: Papel[]): boolean {
    return usuario.value !== null && papeis.includes(usuario.value.papel)
  }

  return { usuario, verificado, autenticado, carregarSessao, entrar, sair, limpar, temPapel }
})
