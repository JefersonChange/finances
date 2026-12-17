<!--
  O QUE É: painel para escolher a cor de um grupo. A cor escolhida sai em hexadecimal (#RRGGBB).
  POR QUE EXISTE: [Spec 16 RN-04] a pessoa não digita o código à mão: clica numa cor pronta ou
    abre o seletor nativo do navegador. Quem grava no banco é a tela de Grupos, via PATCH.
  QUEM USA: views/grupos/GruposView.
  CONCEITOS:
    - [Vue] defineModel: o v-model é a cor atual, já no formato #RRGGBB.
    - O <input type="color"> só devolve minúsculas. Este componente entrega maiúsculas, o mesmo
      formato do CHECK do banco.
  REGRA: não importa store nem service. A tela decide quando salvar.
  VEJA TAMBÉM: docs/specs/16-grupos.md, backend/database/seeders/DatabaseSeeder.php (as mesmas cores).
-->
<script setup lang="ts">
const cor = defineModel<string>({ required: true })

defineProps<{
  /** Nome do grupo, para o leitor de tela saber de quem é a cor. */
  nomeGrupo: string
  desabilitado?: boolean
}>()

/** As mesmas cores do seed, mais um cinza para quem quiser um grupo discreto. */
const sugeridas = [
  { nome: 'Azul', cor: '#1D4ED8' },
  { nome: 'Verde', cor: '#047857' },
  { nome: 'Laranja', cor: '#C2410C' },
  { nome: 'Roxo', cor: '#6D28D9' },
  { nome: 'Cinza', cor: '#475569' },
] as const

function escolher(valor: string): void {
  cor.value = valor.toUpperCase()
}

function aoConfirmar(evento: Event): void {
  const alvo = evento.target
  if (alvo instanceof HTMLInputElement) {
    escolher(alvo.value)
  }
}
</script>

<template>
  <fieldset class="flex flex-col gap-2" :disabled="desabilitado">
    <legend class="text-sm font-medium text-slate-700">Cor de {{ nomeGrupo }}</legend>
    <div class="flex flex-wrap items-center gap-2" role="radiogroup" :aria-label="`Cores sugeridas para ${nomeGrupo}`">
      <button
        v-for="opcao in sugeridas"
        :key="opcao.cor"
        type="button"
        role="radio"
        class="size-9 rounded-full border-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
        :class="cor.toUpperCase() === opcao.cor ? 'border-slate-900' : 'border-white'"
        :style="{ backgroundColor: opcao.cor }"
        :aria-checked="cor.toUpperCase() === opcao.cor"
        :aria-label="`${opcao.nome} ${opcao.cor}`"
        @click="escolher(opcao.cor)"
      />
    </div>
    <label class="flex items-center gap-2 text-sm text-slate-700">
      Outra cor
      <input
        type="color"
        class="size-9 cursor-pointer rounded border border-slate-300 bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
        :value="cor"
        :aria-label="`Outra cor para ${nomeGrupo}`"
        @change="aoConfirmar"
      />
      <span class="font-mono text-slate-600">{{ cor.toUpperCase() }}</span>
    </label>
  </fieldset>
</template>
