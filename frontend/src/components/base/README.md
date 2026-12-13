# components/base

**O que pertence:** componentes reutilizáveis e "burros" (`BaseInput`, `BaseButton`, e na F2 `MoneyInput`, `BaseModal`, `BaseDataTable`...). Recebem tudo por props, `v-model` e slots; acessibilidade (label, foco visível, aria) embutida.

**O que não pertence:** importar store, service, Pinia ou Axios. O lint barra isso (Spec 13 RN-02).

**Exemplo:**
```vue
<BaseInput v-model.trim="email" label="E-mail" tipo="email" :erro="errors.email" />
```
