# Spec 08: Revisão lado a lado (conferência do anexo)

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F3 |
| Depende de | Spec 04, 05, 06 (e 07 para fonte `Modelo`) |
| ADRs relacionados | ADR 1 (proposta vs. fato), ADR 11 (documento anexo) |

## 1. Objetivo
O revisor vê o comprovante à esquerda e os dados fiscais extraídos à direita, confere e marca o anexo como conferido. **Não cria lançamento, não escolhe tipo e não aprova o lançamento** — isso já foi feito (ou será) no cadastro (Spec 04, [ADR 11](../adr/0011-documento-anexo-do-lancamento.md)). O sistema mede quanto o humano precisou corrigir nos campos extraídos.

## 2. Escopo
- **Dentro:** Actions `IniciarRevisao`, `SalvarRevisao`, `AprovarDocumento` (só confere o anexo), `RejeitarDocumento`, `LiberarRevisao`; lock otimista (409); aviso de revisão em andamento; `DocumentViewer`; campos extraídos com fonte/confiança; itens da nota **sem** tipo; atalhos; layout responsivo; métrica de correção humana; botão opcional para copiar valor/data sugeridos para o rascunho do lançamento.
- **Fora:** criar, editar tipo ou aprovar lançamento (Spec 04); extração (Specs 06/07).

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

**Formulário (só dados fiscais)**
- **RN-05:** Campos de cabeçalho da Spec 06 RN-04, pré-preenchidos com o `ExtractionResult`, cada um com fonte e indicador de confiança (faixas da Spec 07 RN-13). Campo sem extração aparece vazio, sem indicador. **Não há** `tipo_id`, direção nem rateio nesta tela.
- **RN-06:** O tipo do lançamento dono do anexo aparece **somente leitura** (nome + direção). Não é editável aqui. Não existe "modo de lançamento" (um / por item / agrupado por tipo): itens extraídos servem para conferir a nota, não viram lançamentos.
- **RN-07:** Validação ao vivo: Σ itens = total gera aviso (Spec 06 RN-18). Não há rateio nesta tela.
- **RN-08:** O revisor pode **copiar** `valor_total` e/ou `data_emissao` conferidos para o rascunho do lançamento (`AtualizarRascunhoLancamento`), sem mudar `tipo_id`. Lançamento já `APROVADO` ou de mês fechado: a cópia é recusada (409); o anexo ainda pode ser conferido.

**Aprovar / rejeitar / salvar**
- **RN-09:** `SalvarRevisao` guarda os valores editados em `documentos.extracao.revisao`, sem criar lançamentos e sem mudar status.
- **RN-10:** `AprovarDocumento`, numa única transação: confere `version` (RN-04), valida os campos fiscais, muda o documento para `APROVADO` (comprovante conferido), grava em `extracao.final` o valor final de cada campo **ao lado** do extraído e limpa `revisando_por`. **Não** chama `CriarRascunhoLancamento` nem `AprovarLancamento`. Se qualquer passo falhar, nada fica gravado.
- **RN-11:** `RejeitarDocumento` exige motivo; documento vai para `REJEITADO`; o lançamento **permanece**.
- **RN-12:** Documento em `FALHA` pode ser conferido à mão: mesmos campos fiscais, vazios; tipo do lançamento continua visível e só leitura.
- **RN-13:** Conferir o anexo **não** esbarra em I7 por si só (não altera lançamento). Copiar valor/data para o rascunho em mês fechado → 409 (Spec 04 RN-15).

**Métrica**
- **RN-14:** Taxa de correção humana por campo e por fonte = campos cujo valor final ≠ extraído ÷ campos extraídos. Calculada por SQL sobre `documentos.extracao` (JSONB) e exibida no Dashboard (Spec 10) como "taxa de correção (últimos 30 dias)".

## 5. Invariantes envolvidas
- **I1:** conferir o anexo **não** aprova o lançamento (RN-10). Só `AprovarLancamento` (Spec 04) grava `aprovado_por`.
- **I7:** RN-13 (cópia de valor/data).
- Texto como dado: os valores extraídos só preenchem a conferência; nenhuma ação acontece sem o clique do revisor.

## 6. Modelo de dados
Nada novo em colunas. Estrutura de `documentos.extracao`:
```json
{ "versao": 1, "campos": {...}, "itens": [...], "avisos": [...],
  "revisao": { "salvo_por": 3, "salvo_em": "...", "dados": {...} },
  "final":   { "aprovado_por": 3, "campos": { "valor_total": { "extraido": "123.45", "final": "123.40", "fonte": "MODELO" } } } }
```
`documentos.lancamento_id` liga o comprovante ao lançamento depois do save (Spec 05 RN-14). Pode ser null na fila se o humano ainda não salvou o rascunho.

## 7. Contratos
- **API** (`/api/v1/documentos/{id}/revisao`):
  - `POST /iniciar` → 200 `{documento, extracao, version, revisando_por}`.
  - `POST /batimento` → 204.
  - `POST /liberar` → 204.
  - `PUT /` `{version, dados}` (salvar) → 200 `{version}` · 409.
  - `POST /aprovar` `{version, campos}` → 200 `{documento}` · 409 (version) · 422. Não recebe `tipo_id` nem `lancamentos`.
  - `POST /copiar-para-lancamento` `{version, campos: ['valor_total','data_emissao']}` → 200 `{lancamento}` · 409 (lançamento aprovado ou mês fechado) · 422.
  - `POST /rejeitar` `{version, motivo}` → 200 · 409 · 422.

## 8. Interface
`RevisaoView` (rota `/documentos/:id/revisao`, `meta.papeis = ['admin','revisor']`, `beforeRouteLeave` com `useUnsavedChanges`).

- **Esquerda — `DocumentViewer`** (carregado com `defineAsyncComponent` + `Suspense`): imagem da página gerada pelo backend (Spec 05 RN-06) desenhada em `canvas` via `useTemplateRef`, para foto e PDF; sem pdf.js ([ADR 4](../adr/0004-extracao-em-cascata.md)); zoom (botões, `Ctrl`+roda), pan (arrastar), rotação 90°, troca de página com `Transition`; **sobreposição SVG** com os `bbox` em coordenadas 0–1 (escala com o zoom). `useDocumentViewer` guarda zoom/pan/rotação.
- **Direita — conferência**: faixa com o lançamento dono (tipo **somente leitura**, descrição, valor atual); `ExtractionField` para cada campo fiscal (selo da fonte, bolinha de confiança com texto acessível); tabela de itens **sem** coluna de tipo; botão "Usar valor/data no rascunho" (RN-08). Sem seletor de modo de lançamento e sem `RateioEditor`.
- **Ligação entre os lados** (`provide`/`inject` com `InjectionKey` tipada — `ContextoRevisao`): passar o mouse ou focar um campo destaca o `bbox` dele; clicar num destaque foca o campo. Campo sem `bbox` não destaca nada.
- **Atalhos** (`useKeyboardShortcuts`, diretiva `v-shortcut`): `Ctrl+Enter` aprova (abre confirmação se houver aviso), `Esc` cancela/fecha modal, `Alt+↑/↓` navega entre campos. Lista de atalhos visível num botão "?".
- **Botões**: Conferir anexo, Rejeitar anexo (modal com motivo, `Teleport`), Salvar rascunho da conferência. Aprovar o **lançamento** fica na tela do lançamento (Spec 04).
- **Estados**: carregando (skeleton nos dois lados); documento em processamento (mensagem + polling até `AGUARDANDO_REVISAO`/`FALHA`); falha de extração (banner "Extração falhou: preencha manualmente" + formulário vazio); arquivo não exibível (mensagem no lado esquerdo, formulário funciona); outro revisor (aviso RN-02); 409 (modal "Outro revisor alterou este documento. Recarregar?" mostrando quem alterou; os dados digitados ficam numa cópia para o usuário não perder o trabalho); 422 nos campos; sucesso (toast + volta para a fila, mantendo filtros via `KeepAlive`); sem permissão (403).
- **Responsivo**: abaixo de 1024 px vira abas "Documento | Formulário" (abas acessíveis por teclado, `role="tablist"`).

## 9. Casos de borda e modos de falha
- Revisor A salva enquanto B aprova → quem chegar depois recebe 409.
- Marca de revisão expirada e A volta depois de 20 min → A consegue salvar se ninguém mexeu (version igual).
- Nota com 200 itens → tabela de itens com `v-memo`; conferência do total, sem gerar lançamentos.
- PDF de 30 páginas → renderiza só a página atual + vizinhas.

## 10. Critérios de aceite
- **RN-04:** Dado A e B com a mesma `version`, quando B aprova e depois A salva, então A recebe 409 e o documento continua `APROVADO`.
- **RN-06/RN-10:** Dado um rascunho com tipo CUSTO e um XML de 3 itens anexado, quando o revisor confere o anexo, então o documento vai para `APROVADO`, **nenhum** lançamento novo é criado, o `tipo_id` não muda e o lançamento continua `RASCUNHO` até `AprovarLancamento`.
- **RN-10:** Dado só a conferência do anexo, quando se consulta relatórios, então o valor **não** entra (lançamento ainda rascunho).
- **RN-08:** Dado rascunho de R$ 80 e extração de R$ 100, quando o revisor copia o valor, então o rascunho passa a R$ 100 e o tipo permanece; lançamento já aprovado → 409.
- **RN-12:** Dado um documento em `FALHA`, quando o revisor preenche os campos fiscais e confere, então o documento vai para `APROVADO` e o lançamento não é aprovado sozinho.
- **RN-14:** Dado um campo extraído "123.45" e final "123.40", então a taxa de correção desse campo conta 1 correção.
- **E2E:** criar lançamento com tipo → anexar XML → ver na fila → conferir anexo → aprovar o lançamento na lista → ver no relatório do item.

## 11. Testes planejados
- Feature: cada Action (inclusive 409 e transação atômica), Policies, mês fechado.
- Vitest: `ExtractionField` (faixas de cor + texto), `useDocumentViewer` (zoom/pan/rotação), conversão bbox → pixels, `useKeyboardShortcuts`, contexto `provide/inject`.
- E2E (Playwright): fluxo completo acima; 409 com duas abas; layout em abas no viewport estreito.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q08.1:** itens extraídos não viram lançamentos; não há "soma dos lançamentos vs. nota" nesta tela (substituída pela Q16.1 / ADR 11).
- **Q08.2:** copiar data de emissão para o rascunho é opcional e explícito (RN-08); o cadastro do lançamento já tem competência.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q08.1 e Q08.2 decididas (RN-08) | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | Implementada (F3). Visualizador desenha as imagens das páginas geradas pelo backend em vez de usar pdf.js (ADR 4). A marca de revisão virou três Actions (`IniciarRevisao`, `RenovarRevisao`, `LiberarRevisao`) | Fim da F3 |
| 2026-12-13 | Conferência do anexo: sem criar lançamento, sem tipo na revisão (ADR 11) | Pedido do usuário |
| 2026-12-13 | E2E termina no relatório do item (ADR 12) | Pedido do usuário (mudança de escopo) |
