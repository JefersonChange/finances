<!--
  O QUE É: tela "Configurações MCP": se o MCP está ligado, em nome de quem ele age, como conectar
    um cliente local e (para admin) as lacunas.
  POR QUE EXISTE: [Spec 12 seção 8] Q12.4: o MCP é só local, com um token fixo gerado na máquina.
    Esta tela NÃO gera token (não há botão para isso de propósito): ela explica o passo a passo
    e mostra o estado atual.
  QUEM USA: rota /configuracoes/mcp (todos os papéis veem o status; só admin vê as lacunas).
  CONCEITOS:
    - [Vue] Estados da tela pelo useApi: carregando (skeleton), erro (tentar de novo) e sucesso.
    - Desligado: mostra o que falta (usuário em MCP_USUARIO_EMAIL e/ou token) em vez de um erro.
    - O token nunca aparece aqui: a API só diz se há um configurado (Spec 12 RN-03).
  VEJA TAMBÉM: components/mcp/PainelLacunasMcp.vue, docs/specs/12-servidor-mcp.md, README.md.
-->
<script setup lang="ts">
import { computed, onMounted } from 'vue'
import BaseBadge from '@/components/base/BaseBadge.vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseSkeleton from '@/components/base/BaseSkeleton.vue'
import PainelLacunasMcp from '@/components/mcp/PainelLacunasMcp.vue'
import { useApi } from '@/composables/useApi'
import { buscarStatusMcp } from '@/services/api/mcp'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const ehAdmin = computed(() => auth.temPapel('admin'))

const {
  dados: status,
  carregando,
  erro,
  executar,
} = useApi(buscarStatusMcp, 'Não foi possível carregar o status do MCP.')

onMounted(() => void executar())

const rotuloPapel = { admin: 'Admin', revisor: 'Revisor', consulta: 'Consulta' } as const

/** O que falta para o MCP ligar, em linguagem de quem administra a máquina. */
const pendencias = computed<string[]>(() => {
  const s = status.value
  if (!s || s.ativo) return []
  const faltas: string[] = []
  if (!s.usuario) {
    faltas.push(
      'Defina MCP_USUARIO_EMAIL no backend/.env com o e-mail de um usuário ativo (recomendado: um revisor só para o MCP).',
    )
  }
  if (!s.token_configurado) {
    faltas.push('Gere o token com make mcp-token.')
  }
  return faltas
})
</script>

<template>
  <section class="flex max-w-3xl flex-col gap-8">
    <header>
      <h1 class="text-2xl font-semibold text-slate-900">Configurações MCP</h1>
      <p class="mt-1 text-slate-600">
        O MCP deixa um assistente de IA no seu computador (ex.: Claude Code ou Claude Desktop)
        consultar os dados e criar <strong>rascunhos</strong> de lançamento. Ele nunca aprova nada:
        os rascunhos esperam a revisão de uma pessoa.
      </p>
    </header>

    <section aria-labelledby="titulo-status" class="flex flex-col gap-3">
      <h2 id="titulo-status" class="text-lg font-semibold text-slate-900">Status</h2>

      <div v-if="carregando && !status" class="flex flex-col gap-2" aria-busy="true">
        <BaseSkeleton altura="1.25rem" largura="40%" />
        <BaseSkeleton altura="1.25rem" largura="60%" />
      </div>

      <div
        v-else-if="erro"
        role="alert"
        class="flex items-center gap-3 rounded-md border border-red-200 bg-red-50 p-3 text-red-800"
      >
        <span>{{ erro }}</span>
        <BaseButton variante="secundario" @click="executar()">Tentar de novo</BaseButton>
      </div>

      <dl v-else-if="status" class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-2">
        <dt class="text-slate-600">Situação</dt>
        <dd>
          <BaseBadge :cor="status.ativo ? 'verde' : 'cinza'">
            {{ status.ativo ? 'Ligado' : 'Desligado' }}
          </BaseBadge>
        </dd>
        <dt class="text-slate-600">Age em nome de</dt>
        <dd>
          <template v-if="status.usuario">
            {{ status.usuario.name }} ({{ rotuloPapel[status.usuario.papel] }})
          </template>
          <template v-else>Nenhum usuário ativo configurado</template>
        </dd>
        <dt class="text-slate-600">Token</dt>
        <dd>{{ status.token_configurado ? 'Configurado' : 'Não configurado' }}</dd>
      </dl>

      <div
        v-if="pendencias.length"
        role="status"
        class="rounded-md border border-amber-200 bg-amber-50 p-3 text-amber-900"
      >
        <p class="font-medium">MCP desligado. Para ligar:</p>
        <ul class="mt-1 list-disc pl-5">
          <li v-for="p in pendencias" :key="p">{{ p }}</li>
        </ul>
      </div>
    </section>

    <section aria-labelledby="titulo-conectar" class="flex flex-col gap-3">
      <h2 id="titulo-conectar" class="text-lg font-semibold text-slate-900">Como conectar</h2>
      <p class="text-sm text-slate-600">
        Feito por quem administra o computador onde o sistema roda. O MCP só aceita conexões desta
        máquina.
      </p>
      <ol class="flex list-decimal flex-col gap-2 pl-5">
        <li>
          No terminal, na pasta do projeto, rode
          <code class="rounded bg-slate-100 px-1">make mcp-token</code>. O token aparece
          <strong>uma única vez</strong>; rodar de novo troca o token e o anterior para de valer.
        </li>
        <li>
          No cliente MCP, adicione um servidor HTTP com a URL
          <code class="rounded bg-slate-100 px-1">{{ status?.url ?? 'http://localhost:8000/mcp' }}</code>
          e o cabeçalho <code class="rounded bg-slate-100 px-1">Authorization: Bearer &lt;token&gt;</code>.
          O comando do passo 1 já mostra o trecho pronto para colar.
        </li>
        <li>
          Teste perguntando, por exemplo: "Qual o ROI de cada item neste ano?". Os números vêm do
          sistema, não do modelo.
        </li>
      </ol>
      <p class="text-sm text-slate-600">
        Não guarde o token em arquivo do projeto (ele daria acesso aos dados). Se ele vazar, rode
        <code class="rounded bg-slate-100 px-1">make mcp-token</code> de novo.
      </p>
    </section>

    <PainelLacunasMcp v-if="ehAdmin" />
  </section>
</template>
