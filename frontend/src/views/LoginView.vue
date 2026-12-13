<!--
  O QUE É: tela de login.
  POR QUE EXISTE: porta de entrada do sistema (Spec 01 RN-01, seção 8). Mostra todos os estados:
    inicial, enviando, erro de campo (422), muitas tentativas (429), erro genérico e sucesso.
  QUEM USA: rota /login (src/router/index.ts), dentro do AuthLayout.
  CONCEITOS:
    - [Vue] Composable de biblioteca: useForm (VeeValidate) guarda valores, erros e "enviando".
    - [Vue] ref: mensagem geral do formulário, reativa.
    - [Vue] useRoute/useRouter: ler `?redirect=` e navegar depois do login.
    - Validação em duas camadas: Zod no front (resposta imediata) e FormRequest no back (a que vale).
  VEJA TAMBÉM: src/schemas/login.ts, src/stores/auth.ts, src/services/api/erros.ts.
-->
<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseButton from '@/components/base/BaseButton.vue'
import { schemaLogin } from '@/schemas/login'
import { useAuthStore } from '@/stores/auth'
import { extrairErros422, statusHttp } from '@/services/api/erros'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const { defineField, errors, handleSubmit, isSubmitting, setErrors } = useForm({
  validationSchema: toTypedSchema(schemaLogin),
})
const [email] = defineField('email')
const [senha] = defineField('password')

// [Vue] ref: mensagem que não pertence a um campo (429, rede fora). Lida pela região aria-live.
const mensagemGeral = ref('')

/** Só aceita caminhos internos ("/algo"): impede `?redirect=https://site-malicioso`. */
function destinoDepoisDoLogin(): string {
  const redirect = route.query.redirect
  return typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//')
    ? redirect
    : '/'
}

const enviar = handleSubmit(async (dados) => {
  mensagemGeral.value = ''
  try {
    await auth.entrar(dados)
    await router.replace(destinoDepoisDoLogin())
  } catch (erro) {
    const errosDeCampo = extrairErros422(erro)
    if (errosDeCampo) {
      setErrors(errosDeCampo)
    } else if (statusHttp(erro) === 429) {
      mensagemGeral.value = 'Muitas tentativas. Aguarde 1 minuto e tente de novo.'
    } else {
      mensagemGeral.value = 'Não foi possível entrar agora. Verifique a conexão e tente de novo.'
    }
  }
})
</script>

<template>
  <form class="flex flex-col gap-4" novalidate @submit="enviar">
    <h1 class="text-xl font-semibold text-slate-900">Entrar</h1>

    <BaseInput
      v-model.trim="email"
      label="E-mail"
      tipo="email"
      autocomplete="username"
      obrigatorio
      :erro="errors.email"
    />
    <BaseInput
      v-model="senha"
      label="Senha"
      tipo="password"
      autocomplete="current-password"
      obrigatorio
      :erro="errors.password"
    />

    <!-- aria-live: o leitor de tela anuncia a mensagem quando ela aparece, sem mover o foco. -->
    <p role="alert" aria-live="assertive" class="min-h-5 text-sm text-red-700">
      {{ mensagemGeral }}
    </p>

    <BaseButton tipo="submit" :carregando="isSubmitting">Entrar</BaseButton>
  </form>
</template>
