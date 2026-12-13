# Spec 08: Revisão lado a lado e aprovação de documento

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F3 |
| Depende de | Spec 04, 05, 06 (e 07 para fonte `Modelo`) |
| ADRs relacionados | ADR 1 (proposta vs. fato) |

## 1. Objetivo
A tela principal do sistema: o revisor vê o comprovante à esquerda e o formulário pré-preenchido à direita, confere, corrige e aprova. Aprovar gera um ou mais lançamentos `APROVADO` com rateio. O sistema também mede quanto o humano precisou corrigir.

## 2. Escopo
- **Dentro:** Actions `IniciarRevisao`, `SalvarRevisao`, `AprovarDocumento`, `RejeitarDocumento`, `LiberarRevisao`; lock otimista (409); aviso de revisão em andamento; `DocumentViewer`; formulário com fonte/confiança; itens com tipo e rateio; atalhos; layout responsivo; métrica de correção humana.
- **Fora:** criação dos lançamentos em si (reusa Actions da Spec 04); extração (Specs 06/07).

## 3. Atores e permissões
- `admin`, `revisor`: revisar, salvar, aprovar, rejeitar.
- `consulta`: sem acesso à tela (Q05.4).

## 4. Regras de negócio
**Revisão em andamento**
- **RN-01:** Abrir a tela chama `IniciarRevisao`, que grava `revisando_por` e `revisando_desde`. A marca vale 15 min e é renovada a cada salvamento e por um "batimento" do front a cada 5 min enquanto a aba está aberta.
- **RN-02:** Se outro usuário estiver revisando (marca não expirada), a tela abre com aviso "Fulano está revisando desde 14:02" e botão "Assumir revisão". Assumir troca `revisando_por` e é auditado. O aviso não bloqueia: quem protege contra sobrescrita é o lock otimista (RN-04).
- **RN-03:** Sair da tela (ou fechar a aba) chama `LiberarRevisao` quando possível; se não der, a marca expira sozinha.

**Lock otimista**
- **RN-04:** Toda escrita (`SalvarRevisao`, `AprovarDocumento`, `RejeitarDocumento`) envia a `version` que o front leu. Se a do banco for diferente → **409** `{message, version_atual, alterado_por}` e nada é gravado. Comparação e incremento num único `UPDATE ... WHERE id = ? AND version = ?`.

**Formulário**
- **RN-05:** Campos de cabeçalho da Spec 06 RN-04, pré-preenchidos com o `ExtractionResult`, cada um com fonte e indicador de confiança (faixas da Spec 07 RN-13). Campo sem extração aparece vazio, sem indicador.
- **RN-06:** O revisor escolhe o **modo de lançamento**: (a) **um lançamento** com o total da nota; (b) **um por item**; (c) **agrupado**: itens agrupados por tipo escolhido. Cada lançamento resultante tem tipo, descrição, valor, competência (padrão: a `data_emissao`, editável) e rateio próprio. Atalho "aplicar este rateio a todos".
- **RN-07:** Validação ao vivo: Σ itens = total (aviso, Spec 06 RN-18) e Σ rateio = 100 em cada lançamento (bloqueia aprovar).
- **RN-08:** Σ lançamentos ≤ total da nota. Se for **menor**, os itens não lançados precisam ser marcados como "ignorados" com motivo curto (3–200), que fica em `extracao.final.ignorados`. Se a soma passar do total → 422.

**Aprovar / rejeitar / salvar**
- **RN-09:** `SalvarRevisao` guarda os valores editados em `documentos.extracao.revisao` (rascunho do formulário), sem criar lançamentos e sem mudar status.
- **RN-10:** `AprovarDocumento`, numa única transação: confere `version` (RN-04), valida tudo, cria os lançamentos chamando `CriarRascunhoLancamento` (`origem = DOCUMENTO`) e em seguida `AprovarLancamento` com o usuário autenticado, muda o documento para `APROVADO`, grava em `extracao.final` o valor final de cada campo **ao lado** do extraído e limpa `revisando_por`. Se qualquer passo falhar, nada fica gravado.
- **RN-11:** `RejeitarDocumento` exige motivo; documento vai para `REJEITADO`; nenhum lançamento é criado.
- **RN-12:** Documento em `FALHA` pode ser revisado (revisão manual): mesmo formulário, campos vazios.
- **RN-13:** Competência em mês fechado → 409 na aprovação (I7).

**Métrica**
- **RN-14:** Taxa de correção humana por campo e por fonte = campos cujo valor final ≠ extraído ÷ campos extraídos. Calculada por SQL sobre `documentos.extracao` (JSONB) e exibida no Dashboard (Spec 10) como "taxa de correção (últimos 30 dias)".

## 5. Invariantes envolvidas
- **I1:** aprovação sempre com usuário autenticado (RN-10 chama `AprovarLancamento`).
- **I3/I4:** cada lançamento criado passa por `ValidarRateio`.
- **I7:** RN-13.
- Texto como dado: os valores sugeridos só preenchem o formulário; nenhuma ação acontece sem o clique do revisor.

## 6. Modelo de dados
Nada novo em colunas. Estrutura de `documentos.extracao`:
```json
{ "versao": 1, "campos": {...}, "itens": [...], "avisos": [...],
  "revisao": { "salvo_por": 3, "salvo_em": "...", "dados": {...} },
  "final":   { "aprovado_por": 3, "campos": { "valor_total": { "extraido": "123.45", "final": "123.40", "fonte": "MODELO" } } } }
```
`lancamentos.documento_id` liga cada lançamento ao documento.

## 7. Contratos
- **API** (`/api/v1/documentos/{id}/revisao`):
  - `POST /iniciar` → 200 `{documento, extracao, version, revisando_por}`.
  - `POST /batimento` → 204.
  - `POST /liberar` → 204.
  - `PUT /` `{version, dados}` (salvar) → 200 `{version}` · 409.
  - `POST /aprovar` `{version, campos, lancamentos:[{tipo_id, descricao, valor, data_competencia, itens_indices?, rateios:[...]}]}` → 200 `{documento, lancamentos:[ids]}` · 409 (version ou mês fechado) · 422.
  - `POST /rejeitar` `{version, motivo}` → 200 · 409 · 422.

## 8. Interface
`RevisaoView` (rota `/documentos/:id/revisao`, `meta.papeis = ['admin','revisor']`, `beforeRouteLeave` com `useUnsavedChanges`).

- **Esquerda — `DocumentViewer`** (carregado com `defineAsyncComponent` + `Suspense`): imagem da página gerada pelo backend (Spec 05 RN-06) desenhada em `canvas` via `useTemplateRef`, para foto e PDF; sem pdf.js ([ADR 4](../adr/0004-extracao-em-cascata.md)); zoom (botões, `Ctrl`+roda), pan (arrastar), rotação 90°, troca de página com `Transition`; **sobreposição SVG** com os `bbox` em coordenadas 0–1 (escala com o zoom). `useDocumentViewer` guarda zoom/pan/rotação.
- **Direita — formulário**: `ExtractionField` para cada campo (valor, selo da fonte, bolinha de confiança com texto acessível "confiança alta/média/baixa", não só cor); tabela de itens editável; seletor de modo (RN-06); um bloco por lançamento com tipo, `MoneyInput` e `RateioEditor`.
- **Ligação entre os lados** (`provide`/`inject` com `InjectionKey` tipada — `ContextoRevisao`): passar o mouse ou focar um campo destaca o `bbox` dele; clicar num destaque foca o campo. Campo sem `bbox` não destaca nada.
- **Atalhos** (`useKeyboardShortcuts`, diretiva `v-shortcut`): `Ctrl+Enter` aprova (abre confirmação se houver aviso), `Esc` cancela/fecha modal, `Alt+↑/↓` navega entre campos. Lista de atalhos visível num botão "?".
- **Botões**: Aprovar, Rejeitar (modal com motivo, `Teleport`), Salvar rascunho.
- **Estados**: carregando (skeleton nos dois lados); documento em processamento (mensagem + polling até `AGUARDANDO_REVISAO`/`FALHA`); falha de extração (banner "Extração falhou: preencha manualmente" + formulário vazio); arquivo não exibível (mensagem no lado esquerdo, formulário funciona); outro revisor (aviso RN-02); 409 (modal "Outro revisor alterou este documento. Recarregar?" mostrando quem alterou; os dados digitados ficam numa cópia para o usuário não perder o trabalho); 422 nos campos; sucesso (toast + volta para a fila, mantendo filtros via `KeepAlive`); sem permissão (403).
- **Responsivo**: abaixo de 1024 px vira abas "Documento | Formulário" (abas acessíveis por teclado, `role="tablist"`).

## 9. Casos de borda e modos de falha
- Revisor A salva enquanto B aprova → quem chegar depois recebe 409.
- Marca de revisão expirada e A volta depois de 20 min → A consegue salvar se ninguém mexeu (version igual).
- Nota com 200 itens → tabela de itens com `v-memo`; modo padrão "um lançamento".
- PDF de 30 páginas → renderiza só a página atual + vizinhas.

## 10. Critérios de aceite
- **RN-04:** Dado A e B com a mesma `version`, quando B aprova e depois A salva, então A recebe 409 e o documento continua `APROVADO`.
- **RN-06/RN-10:** Dada uma NF-e com 3 itens, quando aprovada no modo "um por item" com rateios válidos, então existem 3 lançamentos `APROVADO`, `origem = DOCUMENTO`, com `aprovado_por` = revisor.
- **RN-10:** Dado um rateio inválido no 3º lançamento, quando aprova, então 422 e nenhum lançamento foi criado.
- **RN-08:** Dada uma nota de R$ 100 com um item de R$ 20 marcado como ignorado com motivo, quando aprova R$ 80, então 200; sem motivo, então 422; lançando R$ 120, então 422.
- **RN-12:** Dado um documento em `FALHA`, quando o revisor preenche e aprova, então ele vai para `APROVADO`.
- **RN-14:** Dado um campo extraído "123.45" e final "123.40", então a taxa de correção desse campo conta 1 correção.
- **E2E:** enviar XML de NF-e → ver na fila → abrir revisão → conferir campos → aprovar → ver no relatório do funcionário.

## 11. Testes planejados
- Feature: cada Action (inclusive 409 e transação atômica), Policies, mês fechado.
- Vitest: `ExtractionField` (faixas de cor + texto), `useDocumentViewer` (zoom/pan/rotação), conversão bbox → pixels, `useKeyboardShortcuts`, contexto `provide/inject`.
- E2E (Playwright): fluxo completo acima; 409 com duas abas; layout em abas no viewport estreito.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q08.1:** os lançamentos podem somar menos que a nota, com itens ignorados e motivo; mais que a nota → 422 (RN-08).
- **Q08.2:** a competência padrão é a data de emissão, editável.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q08.1 e Q08.2 decididas (RN-08) | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | Implementada (F3). Visualizador desenha as imagens das páginas geradas pelo backend em vez de usar pdf.js (ADR 4). A marca de revisão virou três Actions (`IniciarRevisao`, `RenovarRevisao`, `LiberarRevisao`) | Fim da F3 |
