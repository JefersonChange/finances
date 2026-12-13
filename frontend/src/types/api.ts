/**
 * O QUE É: formatos genéricos das respostas da API Laravel.
 * POR QUE EXISTE: os Resources embrulham tudo em `data`, e as listas paginadas trazem `meta`.
 * QUEM USA: services/api/*.
 * VEJA TAMBÉM: https://laravel.com/docs/eloquent-resources#pagination
 */

export interface RespostaResource<T> {
  data: T
}

export interface MetaPaginacao {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

export interface Paginado<T> {
  data: T[]
  meta: MetaPaginacao
}
