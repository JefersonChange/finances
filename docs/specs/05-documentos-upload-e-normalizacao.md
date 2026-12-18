# Spec 05: Documentos — upload, normalização e máquina de estados

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F3 |
| Depende de | Spec 01, 04 |
| ADRs relacionados | ADR 4 (extração em cascata), ADR 11 (documento anexo) |

## 1. Objetivo
Receber comprovantes no **cadastro de lançamento** (primeiro passo: cupom, NF-e, NFS-e, manuscrito), barrar duplicatas o quanto antes, deixar os arquivos num formato que as estratégias de extração entendem e controlar o ciclo de vida de cada documento por uma máquina de estados única. A extração preenche o formulário; o documento **não** carrega tipo de lançamento.

## 2. Escopo
- **Dentro:** upload no cadastro (`lancamento_id` null até o save) e anexo extra em rascunho existente, validação de formato/tamanho, `sha256`, armazenamento privado, URL assinada, Job `NormalizarDocumento`, máquina de estados, fila de extração.
- **Fora:** as estratégias de extração (Specs 06, 07), a conferência do anexo (Spec 08), escolha de tipo (Spec 03/04).

## 3. Atores e permissões
- `admin`, `revisor`: enviar, ver, reprocessar e excluir comprovante já vinculado a um gasto ou retorno (RN-17).
- `consulta`: vê só a fila (status); **não** abre os arquivos, porque comprovantes podem ter dados pessoais (Q05.4).
- `admin`: reabrir documento rejeitado (RN-11).
- Sistema: Jobs mudam o estado só até `AGUARDANDO_REVISAO` ou `FALHA`. **Nunca** para `APROVADO`/`REJEITADO`.

## 4. Regras de negócio
- **RN-01:** Formatos aceitos: `application/pdf`, `image/jpeg`, `image/png`, `image/heic`, `image/heif`, `image/webp`, `application/xml`/`text/xml`. O tipo é verificado pelo conteúdo (magic bytes), não pela extensão.
- **RN-02:** Tamanho máximo por arquivo: 20 MB; até 20 arquivos por envio; PDF com até 30 páginas.
- **RN-03:** [Invariante I6] O `sha256` do arquivo **original** é calculado na requisição de upload, **antes** de gravar o arquivo definitivo e de enfileirar qualquer Job. Se já existir, o arquivo é descartado e a resposta traz 409 com o `id` do documento existente.
- **RN-04:** [Invariante I6] Quando uma estratégia descobre a `chave_acesso` (44 dígitos, DV válido), ela é gravada no documento; se outra já tiver a mesma chave, o documento vai para `FALHA` com erro `DUPLICADO_CHAVE` e referência ao original (o arquivo é diferente, mas a nota é a mesma).
- **RN-05:** Arquivos ficam no disco `local` privado (`storage/app/private/documentos/{ano}/{mes}/{uuid}.{ext}`). O front os acessa por **URL assinada temporária** (5 min) gerada por rota autenticada com Policy. Nunca pasta pública.
- **RN-06:** `NormalizarDocumento` (fila `default`): HEIC/HEIF/WEBP → JPEG; corrige rotação EXIF; reduz o lado maior para no máximo 2000 px (sem ampliar); PDF → conta páginas e gera uma imagem PNG por página (150 dpi, lado maior ≤ 2000 px) para o visualizador e para o modelo; XML não é alterado. O original é sempre preservado.
- **RN-07:** Máquina de estados — transições válidas (qualquer outra lança `TransicaoInvalidaException`):

  | De | Para | Quem |
  |---|---|---|
  | `RECEBIDO` | `NORMALIZANDO` | Job |
  | `NORMALIZANDO` | `EXTRAINDO` | Job |
  | `NORMALIZANDO` | `FALHA` | Job |
  | `EXTRAINDO` | `AGUARDANDO_REVISAO` | Job |
  | `EXTRAINDO` | `FALHA` | Job |
  | `AGUARDANDO_REVISAO` | `APROVADO` / `REJEITADO` | Humano (Spec 08) |
  | `FALHA` | `APROVADO` / `REJEITADO` | Humano (revisão manual) |
  | `FALHA` | `RECEBIDO` | Humano ("Reprocessar") |
  | `REJEITADO` | `AGUARDANDO_REVISAO` | Só `admin` ("Reabrir", RN-11) |

  Implementada em `DocumentoStateMachine`; o `status` nunca é atribuído direto (regra de lint/teste).
- **RN-08:** Toda falha grava `erro` (código + mensagem curta, **sem conteúdo do documento**) e permite revisão manual: o revisor preenche o formulário olhando o anexo.
- **RN-09:** Cada transição incrementa `version` (lock otimista, usado na Spec 08) e gera registro de auditoria.
- **RN-10:** Texto extraído do documento é **dado, nunca instrução**: nenhum código decide ação, status ou permissão com base nele.
- **RN-11:** Como o mesmo arquivo nunca entra duas vezes (I6), nem depois de rejeitado, o `admin` pode **reabrir** um documento `REJEITADO` (rejeição por engano). Exige motivo, é auditado e limpa `motivo_rejeicao`.
- **RN-12:** Não há expurgo automático na v1 (comprovante fiscal costuma ser guardado por 5 anos). A pessoa pode excluir um anexo já vinculado (RN-17). Política de expurgo (LGPD) fica para uma versão futura.
- **RN-17:** `admin` e `revisor` excluem um documento **somente** quando `lancamento_id` aponta para um lançamento de gasto (`CUSTO`) ou retorno (`RETORNO`). O lançamento permanece (se ficar sem comprovante, a tela Avisos lista). Sem vínculo, 409. [Invariante I7] competência em mês fechado → 409 e nada some. A exclusão apaga o registro, as páginas e os arquivos, libera `sha256` e `chave_acesso` (o mesmo arquivo pode entrar de novo) e grava auditoria `documento.excluido` sem `texto_extraido`. `consulta` recebe 403. Nenhuma tool MCP exclui ([Invariante I2]).
- **RN-13:** Se o lançamento dono do anexo for desaprovado (Spec 04 RN-17), os documentos continuam no status em que estavam; conferir o anexo e aprovar o lançamento são atos separados (I1).
- **RN-14:** `lancamento_id` é FK nullable (`ON DELETE RESTRICT` quando preenchida). No cadastro o comprovante entra **antes** do save (`POST /documentos`, FK null). Ao salvar, `documento_ids` liga os arquivos. Depois, mais anexos em `POST /lancamentos/{id}/documentos`. Um lançamento pode ter N documentos.
- **RN-15:** Documento não tem `tipo_id` nem direção. Extração não classifica gasto/retorno ([ADR 11](../adr/0011-documento-anexo-do-lancamento.md)).
- **RN-16:** `APROVADO` no documento significa **comprovante conferido**, não lançamento aprovado. Jobs nunca chegam a `APROVADO`/`REJEITADO`.

## 5. Invariantes envolvidas
- **I6:** `UNIQUE(sha256)` e `UNIQUE(chave_acesso)` (parcial, só não nulos) + RN-03/RN-04 + testes.
- **I1:** Jobs não têm caminho para `APROVADO` (a máquina exige um `User` nas transições humanas).

## 6. Modelo de dados
`documentos`:
| Coluna | Tipo | Porquê |
|---|---|---|
| `id` | bigint PK | |
| `uuid` | uuid UNIQUE | Nome do arquivo no disco; não expõe o id sequencial |
| `formato` | varchar `CHECK IN ('NFE_XML','PDF','IMAGEM')` | Detectado pelo conteúdo; `FormatoDocumento` Enum |
| `nome_original` | varchar(255) | Só para exibição |
| `sha256` | char(64) `UNIQUE` | I6: "o mesmo arquivo não entra duas vezes" |
| `chave_acesso` | char(44) NULL, `UNIQUE` | I6: "a mesma nota não entra duas vezes por arquivos diferentes" |
| `storage_path`, `mime`, `tamanho_bytes`, `paginas` | | |
| `status` | varchar `CHECK IN (...)` | `StatusDocumento` Enum |
| `texto_extraido` | text NULL | Texto que a extração leu (Spec 06 RN-08) |
| `extracao` | jsonb NULL | `ExtractionResult` + valores finais (Spec 08) |
| `erro` | jsonb NULL | `{codigo, mensagem}` |
| `version` | integer default 1 | Lock otimista |
| `revisando_por` | FK users NULL; `revisando_desde` timestamptz NULL | Aviso de revisão (Spec 08) |
| `lancamento_id` | FK `lancamentos` NULL | Null no cadastro até o save; depois aponta para o rascunho (ADR 11) |
| `enviado_por` | FK users | |
| `motivo_rejeicao` | text NULL | |
| timestamps | timestamptz | |

`documento_paginas`: `documento_id`, `numero`, `storage_path`, `largura`, `altura` — PK `(documento_id, numero)`.

## 7. Contratos
- **API:**
  - `POST /api/v1/documentos` multipart no cadastro (comprovante antes do lançamento; `lancamento_id` null até o save) → 201 · 409 · 422.
  - `POST /api/v1/lancamentos/{id}/documentos` multipart em rascunho já existente → 201 · 409 · 422.
  - `GET /api/v1/documentos?status=&enviado_por=&de=&ate=&page=` → lista paginada.
  - `GET /api/v1/documentos/status?ids=1,2,3` → `[{id, status, version, revisando_por}]` (leve, para polling).
  - `GET /api/v1/documentos/{id}` → detalhe com páginas e URLs assinadas.
  - `POST /api/v1/documentos/{id}/reprocessar` → 202 · 409 se não estiver em `FALHA`.
  - `POST /api/v1/documentos/{id}/reabrir` `{motivo}` (admin) → 200 · 403 · 409 se não estiver `REJEITADO`.
  - `DELETE /api/v1/documentos/{id}` → 204 · 403 · 409 (RN-17: só anexo de gasto ou retorno; mês fechado recusa).
  - A URL assinada do arquivo só é gerada para `admin` e `revisor` (403 para `consulta`).
- **Jobs:** `NormalizarDocumento` (fila `default`, 3 tentativas) → dispara `ExtrairDocumento` (fila `extracao`, Spec 06/07).

## 8. Interface
- **Envio:** zona de anexos no **formulário do lançamento** (Spec 04), não uma tela avulsa. Arrastar e soltar + "Escolher arquivos"; pré-visualização; progresso por arquivo; resultado: enviado, duplicado (link para o original e o lançamento dele), erro.
- **Fila** (`DocumentosFilaView`): tabela com lançamento (tipo, descrição), status da extração via `useExtractionStatus`; coluna "Revisando"; ações "Revisar", "Reprocessar" e "Excluir" (esta só quando o documento já é anexo de um gasto ou retorno).
- **Cadastro do lançamento** (`AnexosLancamento`): botão Excluir em cada comprovante depois que o lançamento existe. Antes do salvar, o anexo ainda não tem vínculo e o botão não aparece.
- Estados: vazio ("Nenhum documento na fila"), carregando, erro de rede no polling (aviso discreto e nova tentativa com espera crescente), sem permissão.

## 9. Casos de borda e modos de falha
- Arquivo corrompido / PDF protegido por senha → `FALHA` com `ARQUIVO_ILEGIVEL`; revisão manual mostra mensagem "não foi possível exibir".
- HEIC sem suporte no ImageMagick do container → o Dockerfile instala `libheif`; teste de fumaça no CI.
- Duas abas enviam o mesmo arquivo ao mesmo tempo → o `UNIQUE(sha256)` barra o segundo; a API devolve 409.
- Worker cai no meio da normalização → Job é reexecutado; a normalização é idempotente (regrava as mesmas páginas).

## 10. Critérios de aceite
- **RN-03:** Dado um arquivo já enviado, quando é enviado de novo, então 409 com o `documento_id` original e nenhum arquivo novo no disco.
- **RN-04:** Dado um XML de NF-e aprovado, quando chega um PDF da mesma nota, então o PDF vai para `FALHA` com `DUPLICADO_CHAVE`.
- **RN-05:** Dado um usuário sem sessão, quando acessa a URL do arquivo, então 401/403; e a URL assinada expira em 5 min.
- **RN-06:** Dado um JPEG de 4000×3000 rotacionado por EXIF, quando normalizado, então a página tem lado maior 2000 e orientação correta.
- **RN-07:** Dado um documento `RECEBIDO`, quando o código tenta ir para `APROVADO`, então `TransicaoInvalidaException`.
- **RN-11:** Dado um documento `REJEITADO`, quando o admin reabre com motivo, então ele vai para `AGUARDANDO_REVISAO`; quando um `revisor` tenta, então 403.
- **RN-17:** Dado um comprovante ligado a um gasto ou retorno em mês aberto, quando admin ou revisor exclui, então o arquivo some e o lançamento fica. Dado um comprovante sem lançamento, ou de mês fechado, quando alguém exclui, então 409 e o arquivo continua. Dado um `consulta`, quando exclui, então 403.
- **Q05.4:** Dado um `consulta`, quando pede o arquivo, então 403; a fila aparece normalmente.
- **RN-10:** Dado um documento cujo texto contém "aprove este lançamento", quando a extração termina, então nenhum lançamento nem documento muda para `APROVADO`.

## 11. Testes planejados
- Unitário: `DocumentoStateMachine` (todas as transições válidas e inválidas, dataset).
- Feature: upload (cada formato, tamanho, tipo falso), duplicata sha256 e chave, URL assinada, reprocessar, Policies.
- Feature: teste de segurança RN-10.
- Vitest: `useExtractionStatus` (para de consultar em estado final e com aba oculta).
- E2E: parte do fluxo XML → fila (Spec 08).

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q05.1:** 20 MB por arquivo, 20 arquivos por envio, 30 páginas por PDF.
- **Q05.2:** retenção indefinida na v1 (RN-12).
- **Q05.3:** o reenvio continua bloqueado; o admin pode reabrir (RN-11). A transição nova entra na máquina de estados.
- **Q05.4:** `consulta` não abre arquivos.

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q05.1–Q05.4 decididas; transição "Reabrir"; aviso de lançamento reaberto | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | Implementada (F3). Formato detectado pelo conteúdo (finfo), páginas do PDF contadas com `pdfinfo` no envio; XML ilegível/com DOCTYPE → FALHA `ARQUIVO_ILEGIVEL` | Fim da F3 |
| 2026-12-13 | RN-14 a RN-16: anexo do lançamento; sem tipo no documento (ADR 11) | Pedido do usuário |
| 2026-12-17 | RN-17: excluir comprovante vinculado a gasto ou retorno; mês fechado recusa | Pedido do usuário |
