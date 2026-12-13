# Spec 06: Extração determinística (NF-e XML e texto de PDF)

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F3 |
| Depende de | Spec 05 |
| ADRs relacionados | ADR 4 (cascata), ADR 9 (sem MarkItDown) |

## 1. Objetivo
Tirar dados fiscais confiáveis dos documentos **sem modelo de IA** sempre que possível: ler o XML da NF-e e a camada de texto de PDFs. Os dados vêm **só do próprio documento**: nada é consultado fora (sem QR Code, sem portal da SEFAZ). **Não extrai tipo de lançamento nem direção** ([ADR 11](../adr/0011-documento-anexo-do-lancamento.md)). Esses dados chegam à conferência do anexo com confiança alta e com a fonte identificada.

## 2. Escopo
- **Dentro:** interface `DocumentExtractor`, orquestrador da cascata, `NfeXmlExtractor`, `PdfTextLayerExtractor`, DTOs `ExtractionResult`/`CampoExtraido`, validações cruzadas (DV da chave, DV de CNPJ numérico e alfanumérico, soma dos itens, data não futura), Job `ExtrairDocumento`.
- **Fora:** `LocalVisionExtractor` (Spec 07); fórmula final de confiança (Spec 07, que usa as validações definidas aqui); **leitura de QR Code** e consulta à SEFAZ (decisão Q06.1: fora do sistema); XML de NFS-e (Q06.2: fora da v1).

## 3. Atores e permissões
Só o sistema (Job na fila `extracao`). Nenhum humano chama extratores diretamente.

## 4. Regras de negócio
**Contrato**
- **RN-01:** `DocumentExtractor { supports(Documento): bool; extract(Documento): ExtractionResult }`.
- **RN-02:** `ExtractionResult` tem `campos` (mapa nome → `CampoExtraido`), `itens[]` (cada item com `descricao`, `quantidade`, `valor_unitario`, `valor_total`, cada um como `CampoExtraido`), `texto` (texto bruto, vai para `documentos.texto_extraido`), `estrategias` (quais rodaram, em ordem, com duração em ms e se tiveram sucesso) e `avisos[]`.
- **RN-03:** `CampoExtraido = { valor: string|null, confianca: decimal 0–1 (2 casas), fonte: XML|PDF_TEXTO|MODELO, bbox: {pagina, x, y, w, h} | null }`, com `bbox` normalizado de 0 a 1 em relação à página.
- **RN-04:** Campos de cabeçalho: `emitente_cnpj`, `emitente_nome`, `data_emissao`, `valor_total`, `valor_desconto`, `valor_frete`, `chave_acesso`, `numero`, `serie`, `modelo` (55 NF-e, 65 NFC-e, `NFSE`, `OUTRO`). **Não existem** `tipo`, `tipo_id` nem `direcao` no `ExtractionResult`.

**Cascata: a primeira que tiver sucesso vence**
- **RN-05:** Ordem: `NfeXmlExtractor` → `PdfTextLayerExtractor` → `LocalVisionExtractor` (Spec 07). [Decisão] Vai do mais barato e mais confiável para o mais caro e menos confiável ([ADR 4](../adr/0004-extracao-em-cascata.md)).
- **RN-06:** Para cada estratégia, na ordem: se `supports` for falso, pula. Se for verdadeiro, roda `extract`. Há **sucesso** quando o resultado tem `valor_total` preenchido e normalizável. No primeiro sucesso, a cascata **para** e o resultado dessa estratégia é usado **inteiro**: as estratégias não se combinam (Q06.1). Os resultados das tentativas sem sucesso são descartados, mas ficam listados em `estrategias` com o motivo.
- **RN-07:** Se nenhuma estratégia tiver sucesso, o documento vai para `AGUARDANDO_REVISAO` com o aviso `EXTRACAO_INCOMPLETA`, e o formulário usa o resultado parcial da **última** estratégia que rodou (ou fica vazio). `FALHA` é só para erro técnico: arquivo ilegível, timeout, dependência ausente ou duplicata.
- **RN-08:** `documentos.texto_extraido` recebe o texto da estratégia vencedora; se ela não produz texto, recebe a camada de texto do PDF, quando existir (Spec 15).

**NfeXmlExtractor**
- **RN-09:** Suporta XML cuja raiz é `nfeProc` ou `NFe` no namespace `http://www.portalfiscal.inf.br/nfe`. Lê `infNFe/@Id` (chave), `emit/CNPJ`, `emit/xNome`, `ide/dhEmi`, `ide/mod`, `ide/serie`, `ide/nNF`, `total/ICMSTot/vNF`, `vDesc`, `vFrete` e cada `det/prod` (`xProd`, `qCom`, `vUnCom`, `vProd`). Fonte `XML`; `bbox = null`.
- **RN-10:** O XML é lido com proteção contra XXE (`LIBXML_NONET`, sem entidades externas) e com limite de tamanho.
- **RN-11:** XML que não é NF-e (inclusive XML de NFS-e) → `supports = false`; se nenhuma estratégia suportar, `FALHA` com `FORMATO_NAO_SUPORTADO`.

**PdfTextLayerExtractor** (sem modelo)
- **RN-12:** Suporta PDF cuja camada de texto (`pdftotext -layout` e `-bbox-layout` via `Process`) tem pelo menos 50 caracteres não brancos por página.
- **RN-13:** Extrai por expressões regulares documentadas e testadas: chave de acesso impressa (44 dígitos, com ou sem espaços), CNPJs (numérico e alfanumérico), datas `dd/mm/aaaa`, valores depois de rótulos ("VALOR TOTAL", "TOTAL R$", "Valor a Pagar", "Valor Líquido da Nota"...) e linhas de itens quando o layout permitir. Fonte `PDF_TEXTO`, `bbox` a partir das coordenadas do `pdftotext`.
- **RN-14:** Quando a chave impressa tem DV válido, `emitente_cnpj`, `modelo`, `serie`, `numero` e ano/mês podem ser tirados **da própria chave** (posições 7–20, 21–22, 23–25, 26–34 e 3–6). Isso é leitura do documento, não consulta externa.

**Validações cruzadas** (classe `ValidacoesFiscais`, reutilizada pelo `SensitiveDataMasker`)
- **RN-15:** DV da chave de acesso: módulo 11 sobre as 43 primeiras posições, com pesos de 2 a 9 da direita para a esquerda; resto 0 ou 1 → DV 0.
- **RN-16:** DV de CNPJ numérico e **alfanumérico**: as 12 primeiras posições são `[0-9A-Z]`, com valor `ord(c) − 48`; os 2 DVs são numéricos, por módulo 11 (pesos 5..2,9..2 e 6..2,9..2). CNPJ com todos os caracteres iguais é inválido.
- **RN-17:** Σ (`valor_total` dos itens) − `valor_desconto` + `valor_frete` = `valor_total`, com tolerância de R$ 0,01 (comparação em centavos inteiros).
- **RN-18:** `data_emissao` não pode ser futura (fuso `America/Sao_Paulo`).
- **RN-19:** Toda validação que falha gera um aviso no resultado e alimenta a confiança (Spec 07).
- **RN-20:** Valores monetários extraídos são strings decimais normalizadas (`"1234.56"`), nunca `float`.

## 5. Invariantes envolvidas
- **I5:** RN-20.
- **I6:** a `chave_acesso` encontrada alimenta a checagem de duplicidade (Spec 05, RN-04).
- Texto como dado (Spec 05, RN-10): nenhum extrator executa nem interpreta instruções do texto.

## 6. Modelo de dados
Nada novo além de `documentos.extracao` (JSON do `ExtractionResult`) e `documentos.texto_extraido`.

## 7. Contratos
- **Job:** `ExtrairDocumento(documentoId)` na fila `extracao`, 1 worker, timeout de 300 s, 2 tentativas. Transições: `NORMALIZANDO → EXTRAINDO → AGUARDANDO_REVISAO | FALHA`.
- **Formato de `documentos.extracao`** (exemplo):
  ```json
  { "versao": 1,
    "campos": { "valor_total": { "valor": "123.45", "confianca": 1.0, "fonte": "XML", "bbox": null } },
    "itens": [ ... ],
    "estrategias": [ {"nome": "NfeXmlExtractor", "ms": 12, "sucesso": true} ],
    "avisos": [ {"codigo": "SOMA_ITENS_DIVERGE", "detalhe": "diferença de R$ 0,50"} ] }
  ```

## 8. Interface
Não tem tela própria. O resultado aparece na conferência do anexo (Spec 08).

## 9. Casos de borda e modos de falha
- XML de NF-e de homologação (`tpAmb = 2`) → aviso `NFE_HOMOLOGACAO`; não bloqueia.
- PDF com camada de texto que só tem cabeçalho (sem total) → sem sucesso; a cascata segue para o modelo (Spec 07), que pode receber essa camada de texto como contexto extra.
- Várias chaves de acesso no mesmo PDF → usa a primeira com DV válido e gera aviso `CHAVES_MULTIPLAS`.
- `pdftotext` ausente → erro de configuração claro no log e `FALHA` com `DEPENDENCIA_AUSENTE`.

## 10. Critérios de aceite
- **RN-09:** Dado o XML de NF-e de exemplo, quando extraído, então `valor_total`, `emitente_cnpj`, `data_emissao`, `chave_acesso` e os itens batem com o gabarito, todos com fonte `XML`.
- **RN-10:** Dado um XML com entidade externa (XXE), quando extraído, então a entidade não é resolvida.
- **RN-06:** Dado um PDF com camada de texto que tem o total, quando extraído, então o modelo **não** é chamado; dado um PDF sem o total no texto, então o `LocalVisionExtractor` roda e o resultado dele é usado inteiro.
- **RN-14:** Dado um PDF sintético com a chave impressa, então `emitente_cnpj` sai da chave com DV conferido.
- **RN-15/16:** Dado o dataset de chaves e CNPJs (válidos, DV errado, alfanuméricos), então a validação acerta todos.
- **RN-17:** Dados itens somando R$ 100,00, desconto de R$ 5,00, frete R$ 0 e total R$ 95,00, então não há aviso; com total R$ 96,00, aviso `SOMA_ITENS_DIVERGE`.

## 11. Testes planejados
- Unitário: `ValidacoesFiscais` (datasets), cada extrator com fixtures sintéticas, orquestrador da cascata (ordem, parada no primeiro sucesso, descarte dos parciais, `EXTRACAO_INCOMPLETA`).
- Feature: Job completo XML → `AGUARDANDO_REVISAO`.
- Fixtures em `backend/tests/fixtures/documentos/`: XML de NF-e fictícia (CNPJ gerado com DV válido) e PDF com camada de texto sintética. Nenhum dado real.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q06.1:** **sem QR Code**: os dados vêm só do que está escrito no documento, sem acessar nada externo. O `NfceQrCodeExtractor` do PROMPT sai da v1 (**isso muda o PROMPT**, seção 6.4 e entrega da F3; o ADR 4 registra). A cascata segue a regra do PROMPT: a primeira estratégia com sucesso vence, sem combinar campos.
- **Q06.2:** sem `NfseXmlExtractor` na v1.
- **Q06.3 / Q06.4:** não se aplicam mais (não há leitura de QR nem consulta à SEFAZ).

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Removido `NfceQrCodeExtractor` e a fonte `QR`; cascata "primeira vence" com sucesso = `valor_total` preenchido; chave impressa lida do texto | Respostas do usuário (Q06.1, Q06.2) |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | Implementada (F3). Esclarecido RN-07/RN-11: se nenhuma estratégia suporta o arquivo, XML → FALHA `FORMATO_NAO_SUPORTADO`; foto/PDF → revisão com `EXTRACAO_INCOMPLETA` (antes da F4 nenhuma estratégia lê fotos). `bbox` calculado com BigDecimal (sem float, I5). `CalculadoraConfianca` (Spec 07) antecipada | Fim da F3 |
| 2026-12-13 | RN-04: extração sem tipo/direção (ADR 11) | Pedido do usuário |
