/**
 * O QUE É: registra atalhos de teclado de uma tela ("ctrl+enter", "alt+arrowdown"...).
 * POR QUE EXISTE: [Spec 08 seção 8] quem revisa dezenas de notas por dia usa o teclado:
 *   Ctrl+Enter aprova, Alt+↑/↓ navega entre campos. A lista também alimenta o painel "?".
 * QUEM USA: RevisaoView; a diretiva v-shortcut (directives/shortcut.ts) usa `combinacaoDoEvento`.
 * CONCEITOS:
 *   - Combinação normalizada: modificadores em ordem fixa (ctrl, alt, shift) + tecla minúscula.
 *     `Meta` (⌘ no Mac) conta como ctrl.
 *   - [Vue] onMounted/onBeforeUnmount: o ouvinte vive enquanto a tela existe.
 *   - [Vue] onActivated/onDeactivated: dentro de KeepAlive, a tela escondida não reage a atalhos.
 */
import { onActivated, onBeforeUnmount, onDeactivated, onMounted } from 'vue'

export interface Atalho {
  combinacao: string
  descricao: string
  acao: (evento: KeyboardEvent) => void
}

export function combinacaoDoEvento(evento: KeyboardEvent): string {
  const partes: string[] = []
  if (evento.ctrlKey || evento.metaKey) partes.push('ctrl')
  if (evento.altKey) partes.push('alt')
  if (evento.shiftKey) partes.push('shift')
  partes.push(evento.key.toLowerCase())
  return partes.join('+')
}

export function useKeyboardShortcuts(atalhos: Atalho[]) {
  function aoTeclar(evento: KeyboardEvent) {
    const combinacao = combinacaoDoEvento(evento)
    const atalho = atalhos.find((a) => a.combinacao === combinacao)
    if (atalho) {
      evento.preventDefault()
      atalho.acao(evento)
    }
  }
  const ligar = () => window.addEventListener('keydown', aoTeclar)
  const desligar = () => window.removeEventListener('keydown', aoTeclar)

  onMounted(ligar)
  onActivated(ligar)
  onDeactivated(desligar)
  onBeforeUnmount(desligar)

  return { atalhos }
}
