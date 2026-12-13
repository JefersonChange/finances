<!--
  O QUE É: modal de confirmação do "Fechar mês": mostra as pendências do mês e, sem pendências,
    permite fechar.
  POR QUE EXISTE: [Spec 10 RN-12, seção 8] fechar é irreversível (Q10.2): a pessoa precisa ver o
    que falta e confirmar sabendo que o mês não reabre. O backend confere tudo de novo.
  QUEM USA: RelatoriosView (só admin vê o botão; o backend devolve 403 para os outros).
  CONCEITOS:
    - [Vue] watch no `aberto`: cada vez que abre, busca as pendências atualizadas.
    - 409 do POST pode trazer `pendencias` (alguém criou um rascunho no meio do caminho): a lista
      é atualizada com o que o backend mandou.
  VEJA TAMBÉM: backend/app/Actions/Periodos/FecharPeriodo.php, ListarPendenciasDoMes.php.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import { corpoDoErro, extrairErros422, mensagemDoErro } from '@/services/api/erros'
import { buscarPendencias, fecharPeriodo } from '@/services/api/relatorios'
import type { PendenciasFechamento, PeriodoFechado } from '@/types/relatorio'
import type { Direcao } from '@/types/lancamento'
import { rotaEditarDeLancamento } from '@/utils/rotasFuncionarioLancamento'
import { formatarCompetencia, formatarData, formatarMoeda } from '@/utils/formatar'

function rotaRascunhoPendente(r: PendenciasFechamento['rascunhos'][number]) {
  return rotaEditarDeLancamento(r.id, r.direcao as Direcao, r.funcionario_id)
}

const props = defineProps<{ competencia: string }>()
const aberto = defineModel<boolean>('aberto', { default: false })
const emit = defineEmits<{ fechado: [periodo: PeriodoFechado] }>()

const pendencias = ref<PendenciasFechamento | null>(null)
const carregando = ref(false)
const enviando = ref(false)
const erro = ref('')

const temPendencias = computed(
  () =>
    !!pendencias.value &&
    (pendencias.value.rascunhos.length > 0 || pendencias.value.documentos.length > 0),
)

watch(aberto, async (estaAberto) => {
  if (!estaAberto) return
  erro.value = ''
  pendencias.value = null
  carregando.value = true
  try {
    pendencias.value = await buscarPendencias(props.competencia)
  } catch (e) {
    erro.value = mensagemDoErro(e, 'Não foi possível conferir as pendências do mês.')
  } finally {
    carregando.value = false
  }
})

async function confirmar(): Promise<void> {
  enviando.value = true
  erro.value = ''
  try {
    const periodo = await fecharPeriodo(props.competencia)
    emit('fechado', periodo)
    aberto.value = false
  } catch (e) {
    const corpo = corpoDoErro<{ pendencias: PendenciasFechamento }>(e)
    if (corpo?.pendencias) pendencias.value = corpo.pendencias
    const campos = extrairErros422(e)
    erro.value = campos
      ? Object.values(campos).join(' ')
      : mensagemDoErro(e, 'Não foi possível fechar o mês.')
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <BaseModal v-model:aberto="aberto" :titulo="`Fechar ${formatarCompetencia(props.competencia)}`">
    <div class="flex flex-col gap-4 text-sm">
      <p class="text-slate-700">
        Depois de fechado,
        <strong>nenhum lançamento deste mês pode ser criado, editado, aprovado ou excluído</strong>,
        e o mês não reabre. Correções viram um lançamento de ajuste no mês corrente.
      </p>

      <p v-if="carregando" aria-live="polite">Conferindo pendências…</p>

      <template v-else-if="pendencias">
        <div
          v-if="temPendencias"
          role="alert"
          class="rounded-md border border-amber-300 bg-amber-50 p-3"
        >
          <p class="font-medium text-amber-900">Resolva antes de fechar:</p>
          <ul v-if="pendencias.rascunhos.length" class="mt-2 list-disc pl-5">
            <li v-for="r in pendencias.rascunhos" :key="`r${r.id}`">
              <RouterLink
                v-if="rotaRascunhoPendente(r)"
                :to="rotaRascunhoPendente(r)!"
                class="text-blue-700 underline"
              >
                Rascunho #{{ r.id }}: {{ r.descricao }}
              </RouterLink>
              <span v-else>Rascunho #{{ r.id }}: {{ r.descricao }}</span>
              ({{ formatarMoeda(r.valor) }}, {{ formatarData(r.data_competencia) }})
            </li>
          </ul>
          <ul v-if="pendencias.documentos.length" class="mt-2 list-disc pl-5">
            <li v-for="d in pendencias.documentos" :key="`d${d.id}`">
              <RouterLink
                :to="{ name: 'documento-revisao', params: { id: d.id } }"
                class="text-blue-700 underline"
              >
                Documento #{{ d.id }}: {{ d.nome_original }}
              </RouterLink>
              ({{ d.status }}, emitido em {{ formatarData(d.data_emissao) }})
            </li>
          </ul>
        </div>
        <p v-else class="text-green-800">Nenhuma pendência: o mês pode ser fechado.</p>
      </template>

      <p v-if="erro" role="alert" class="text-red-700">{{ erro }}</p>
    </div>
    <template #rodape>
      <BaseButton variante="secundario" @click="aberto = false">Cancelar</BaseButton>
      <BaseButton
        variante="perigo"
        :carregando="enviando"
        :desabilitado="carregando || !pendencias || temPendencias"
        @click="confirmar"
      >
        Fechar mês
      </BaseButton>
    </template>
  </BaseModal>
</template>
