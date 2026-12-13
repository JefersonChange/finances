# Spec 05: Documentos — upload, normalização e máquina de estados

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F3 |
| Depende de | Spec 01, 04 |
| ADRs relacionados | ADR 4 (extração em cascata) |

## 1. Objetivo
Receber comprovantes (cupom, NF-e, NFS-e, manuscrito) em vários formatos, barrar duplicatas o quanto antes, deixar os arquivos num formato que as estratégias de extração entendem e controlar o ciclo de vida de cada documento por uma máquina de estados única.

## 2. Escopo
- **Dentro:** upload múltiplo, validação de formato/tamanho, `sha256`, armazenamento privado, URL assinada para visualizar, Job `NormalizarDocumento`, máquina de estados, tela de envio e tela de fila.
- **Fora:** as estratégias de extração (Specs 06, 07), a tela de revisão e a aprovação (Spec 08).

## 3. Atores e permissões
- `admin`, `revisor`: enviar, ver, reprocessar.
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
- **RN-12:** Os arquivos são guardados por tempo indeterminado na v1 (comprovante fiscal costuma ser guardado por 5 anos). Política de expurgo (LGPD) fica para uma versão futura.
- **RN-13:** Se um lançamento de um documento `APROVADO` for desaprovado (Spec 04 RN-17), o documento continua `APROVADO` e o detalhe mostra o aviso "um lançamento desta nota foi reaberto".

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
| `texto_extraido` | text NULL | RAG futuro (Spec 15) |
| `extracao` | jsonb NULL | `ExtractionResult` + valores finais (Spec 08) |
| `erro` | jsonb NULL | `{codigo, mensagem}` |
| `version` | integer default 1 | Lock otimista |
| `revisando_por` | FK users NULL; `revisando_desde` timestamptz NULL | Aviso de revisão (Spec 08) |
| `enviado_por` | FK users | |
| `motivo_rejeicao` | text NULL | |
| timestamps | timestamptz | |

`documento_paginas`: `documento_id`, `numero`, `storage_path`, `largura`, `altura` — PK `(documento_id, numero)`.

## 7. Contratos
- **API:**
  - `POST /api/v1/documentos` multipart (um arquivo por requisição; o front envia em paralelo para ter progresso individual) → 201 `DocumentoResource` · 409 `{message, documento_id}` (duplicado) · 422 (formato/tamanho).
  - `GET /api/v1/documentos?status=&enviado_por=&de=&ate=&page=` → lista paginada.
  - `GET /api/v1/documentos/status?ids=1,2,3` → `[{id, status, version, revisando_por}]` (leve, para polling).
  - `GET /api/v1/documentos/{id}` → detalhe com páginas e URLs assinadas.
  - `POST /api/v1/documentos/{id}/reprocessar` → 202 · 409 se não estiver em `FALHA`.
  - `POST /api/v1/documentos/{id}/reabrir` `{motivo}` (admin) → 200 · 403 · 409 se não estiver `REJEITADO`.
  - A URL assinada do arquivo só é gerada para `admin` e `revisor` (403 para `consulta`).
- **Jobs:** `NormalizarDocumento` (fila `default`, 3 tentativas) → dispara `ExtrairDocumento` (fila `extracao`, Spec 06/07).

## 8. Interface
- **Envio** (`DocumentosEnvioView`): área de arrastar e soltar + botão "Escolher arquivos" (acessível por teclado); pré-visualização (miniatura para imagem, ícone para PDF/XML); barra de progresso por arquivo (`onUploadProgress` do Axios); resultado por arquivo: enviado, duplicado (link para o original), erro.
- **Fila** (`DocumentosFilaView`): tabela com status em tempo real via `useExtractionStatus` (polling a cada 3 s só dos documentos não finais; para quando a aba fica oculta); coluna "Revisando" com nome de quem está revisando; ações "Revisar" e "Reprocessar".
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
