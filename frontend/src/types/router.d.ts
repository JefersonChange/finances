/**
 * O QUE É: tipo dos campos `meta` das rotas.
 * POR QUE EXISTE: sem isto, `route.meta.papeis` seria `unknown` e o TypeScript não pegaria erros
 *   como `papeis: ['adm']`.
 * CONCEITOS:
 *   - Module augmentation: acrescenta campos a uma interface de uma biblioteca (vue-router).
 * VEJA TAMBÉM: src/router/index.ts.
 */
import 'vue-router'
import type { Papel } from './usuario'

declare module 'vue-router' {
  interface RouteMeta {
    /** Rota acessível sem login (ex.: /login). */
    publica?: boolean
    /** Papéis que podem abrir a rota. Ausente = qualquer usuário logado. */
    papeis?: Papel[]
    /** Texto da aba do navegador. */
    titulo?: string
    /** Custos (CUSTO) ou retornos (RETORNO) no contexto do funcionário (Spec 04 seção 8). */
    direcao?: import('./lancamento').Direcao
  }
}
