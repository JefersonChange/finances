# ADR 14: Gráficos com Apache ECharts

| Campo | Valor |
|---|---|
| Status | Aceito (confirmado pelo usuário em 2026-12-17) |
| Data | 2026-12-17 |
| Specs | 10, 13 |

## Contexto

O [PROMPT](../../PROMPT.md) (seção 8.1) e a Spec 13 (RN-01) pediam `vue-chartjs` + Chart.js para o gráfico de evolução do dashboard e da ficha do item (Spec 10, seção 8). O usuário pediu para passar a usar o [Apache ECharts](https://github.com/apache/echarts).

A licença do ECharts é Apache License 2.0 (uso gratuito, inclusive comercial, com a obrigação de manter a licença e os avisos de atribuição na distribuição). Partes internas embutem o d3.js sob BSD 3-Clause. Não é MIT.

Os números do gráfico continuam vindo do SQL (ADR 5) e entram na biblioteca em centavos inteiros (I5).

## Decisão

1. **A biblioteca de gráficos é `echarts`.** O gráfico de evolução (linha de investimento e de retorno) registra só o que usa: linha, grade, legenda, dica e renderizador canvas.
2. **O pacote continua assíncrono.** `GraficoEvolucao` faz `import()` no setup, e o `Suspense` do `PainelEvolucao` mostra o skeleton enquanto o arquivo baixa. Se o canvas não existir (teste sem navegador), o painel cai na tabela, como já fazia.
3. **Os pontos são centavos inteiros.** O eixo e a dica só formatam o texto com `Intl`, via `formatarCentavos`. A posição automática do eixo pode não cair num inteiro; nesse caso o texto arredonda só para exibir. O dado da série não vira float.

## Alternativas consideradas

- **Ficar com `vue-chartjs` + Chart.js:** já estava no projeto e cobria o gráfico de linha. O usuário pediu o ECharts no lugar.
- **Manter as duas bibliotecas:** o pacote ficaria com dois desenhadores de gráfico para a mesma tela. A spec passa a citar uma só.

## Consequências

- `chart.js` e `vue-chartjs` saem do `package.json`. Entra `echarts`.
- Quem distribui o frontend precisa acompanhar a licença Apache-2.0 (cópia da licença e avisos de atribuição). O npm já leva esses arquivos dentro do pacote.
- O componente deixa de usar o `<Line>` do vue-chartjs e chama `echarts.init` num elemento.
