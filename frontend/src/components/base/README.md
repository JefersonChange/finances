# components/base

**O que pertence:** componentes reutilizáveis e "burros". Recebem tudo por props, `v-model` e slots; acessibilidade (label ligado, foco visível, aria, teclado) embutida. Por que são próprios e não de uma biblioteca: [ADR 10](../../../../docs/adr/0010-componentes-base-proprios.md).

**O que não pertence:** importar store, service, Pinia ou Axios. O lint barra isso (Spec 13 RN-02), e `src/__tests__/regrasDeArquitetura.spec.ts` prova que a regra dispara.

| Componente                | Para quê                                            | Recurso do Vue em destaque                                 |
| ------------------------- | --------------------------------------------------- | ---------------------------------------------------------- |
| `BaseButton`              | Botão com variantes e "carregando"                  | slot padrão                                                |
| `BaseInput`               | Campo de texto/data com label, ajuda e erro         | `defineModel` + `.trim`, `useTemplateRef` + `defineExpose` |
| `BaseTextarea`            | Texto longo com contador                            | `defineModel`                                              |
| `BaseCheckbox`            | Caixa de seleção                                    | `defineModel<boolean>`                                     |
| `BaseSelect<V>`           | `<select>` nativo com grupos                        | componente genérico                                        |
| `MoneyInput`              | Dinheiro em **centavos inteiros** (I5)              | `defineModel`, `watch`                                     |
| `BaseModal`               | Diálogo com foco preso, Esc e devolução de foco     | `Teleport`, `Transition`, `v-click-outside`                |
| `BaseDataTable<T>`        | Tabela com slot por coluna e estados                | genérico, scoped slots, `TransitionGroup`, `v-memo`        |
| `BaseTabs<K>`             | Abas WAI-ARIA (setas trocam)                        | genérico, slots dinâmicos                                  |
| `BasePaginacao`           | Anterior / Próxima                                  | `defineModel<number>`                                      |
| `BaseToast` / `ToastHost` | Notificações em região `aria-live`                  | `Teleport`, `TransitionGroup`                              |
| `BaseSkeleton`            | Bloco "carregando"                                  |                                                            |
| `BaseBadge`               | Etiqueta com texto (cor nunca é a única informação) |                                                            |
| `ErrorBoundary`           | Erro numa página não derruba o app                  | `onErrorCaptured`                                          |

**Exemplo:**

```vue
<BaseDataTable
  :colunas="colunas"
  :linhas="funcionarios"
  legenda="Funcionários"
  :carregando="carregando"
>
  <template #cell-ativo="{ linha }">
    <BaseBadge :cor="linha.ativo ? 'verde' : 'cinza'">{{ linha.ativo ? 'Ativo' : 'Inativo' }}</BaseBadge>
  </template>
</BaseDataTable>
```
