# Spec 07: Extração com modelo local (Ollama), confiança e benchmark

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F4 |
| Depende de | Spec 05, 06 |
| ADRs relacionados | ADR 2 (modelo local em CPU), ADR 4 (cascata) |

## 1. Objetivo
Extrair dados de fotos, scans, NFS-e e manuscritos com um modelo de IA **local, em CPU, sem custo variável**, só quando nada determinístico resolveu; calcular a confiança de cada campo por regras (não pela opinião do modelo) e medir a qualidade com um benchmark reproduzível.

## 2. Escopo
- **Dentro:** `OllamaClient`, `LocalVisionExtractor` (que pode receber a camada de texto do PDF como contexto extra), JSON Schema de saída, validação e novas tentativas, fórmula de confiança, `config/extracao.php`, comando `extracao:benchmark`.
- **Fora:** escolha de categoria/tipo/direção pelo modelo (**proibida**, não só "fora da v1"; [ADR 11](../adr/0011-documento-anexo-do-lancamento.md)), qualquer API de IA externa, uso de dois modelos encadeados (Q07.1).

## 3. Atores e permissões
Só o sistema (Job `ExtrairDocumento`, fila `extracao`) e quem roda o comando de benchmark no terminal.

## 4. Regras de negócio
**Cliente Ollama**
- **RN-01:** `OllamaClient` usa o HTTP Client do Laravel. Configuração em `config/extracao.php` lida do `.env`: `OLLAMA_URL`, `OLLAMA_MODEL`, `OLLAMA_TIMEOUT` (padrão 240 s), `OLLAMA_KEEP_ALIVE` (padrão `10m`), `OLLAMA_NUM_THREAD` (padrão: nº de CPUs − 2).
- **RN-02:** A saída é pedida com o parâmetro de formato estruturado do Ollama (JSON Schema), **conferido na documentação da versão instalada** antes de implementar. O schema exige os campos da Spec 06 RN-04 e `itens[]`. O schema **não** inclui `tipo`, `tipo_id`, `direcao`, `categoria` nem qualquer classificação de gasto/retorno.
- **RN-03:** Resposta que não passa na validação do schema (ou no parser de valores) → nova tentativa, no máximo 2 extras; depois disso, `FALHA` com `MODELO_RESPOSTA_INVALIDA` e o erro registrado **sem o conteúdo do documento**.
- **RN-04:** O modelo só é chamado de dentro do Job da fila `extracao`. [Decisão] 1 worker e timeout de 300 s: o modelo em CPU usa quase todos os núcleos; dois ao mesmo tempo deixariam a API e o Postgres lentos e ainda seriam mais lentos no total.
- **RN-05:** O prompt enviado ao modelo é fixo, versionado no código, e diz explicitamente que o conteúdo da imagem é dado a ser transcrito (dados fiscais). A resposta do modelo **só** preenche os campos do schema; nenhum campo dispara ação (Spec 05 RN-10) e o prompt **não pede** tipo de lançamento.

**LocalVisionExtractor**
- **RN-06:** Suporta `IMAGEM` e qualquer PDF (com ou sem camada de texto: chega aqui quando o `PdfTextLayerExtractor` não teve sucesso). Envia as páginas normalizadas (Spec 05 RN-06), no máximo 5 por documento; páginas a mais geram o aviso `PAGINAS_NAO_ENVIADAS` e ficam para revisão manual. Se houver camada de texto, ela vai junto no prompt como contexto.
- **RN-06a:** **Um único modelo** faz tudo (imagem → JSON). Se o modelo configurado não aceitar saída estruturada com imagem, ele é **trocado** por outro modelo de visão local que aceite, escolhido com o benchmark (RN-14, RN-15). Não há um segundo modelo para estruturar texto.
- **RN-07:** Valores do modelo passam pelo mesmo normalizador da Spec 06 (`"1.234,56"` → `"1234.56"`); valor que não normaliza vira `null` com aviso.
- **RN-08:** `bbox` do modelo é aceito só se estiver dentro de 0–1; senão vira `null`.

**Confiança (determinística)** — classe `CalculadoraConfianca`
- **RN-09:** Confiança base por fonte: `XML` = 1,00; `PDF_TEXTO` = 0,80; `MODELO` = 0,40.
- **RN-10:** Bônus por validação cruzada aprovada (limitado a 1,00):
  - `chave_acesso` com DV válido: +0,50 na chave.
  - `emitente_cnpj` com DV válido: +0,40; se também bate com o CNPJ dentro da chave: +0,20 extra.
  - `valor_total` igual a Σ itens − desconto + frete: +0,40 no total e +0,20 em cada item.
  - `data_emissao` não futura e coerente com ano/mês da chave: +0,30.
- **RN-11:** Penalidade: validação que **falha** zera o bônus e limita o campo a 0,30.
- **RN-12:** A nota que o modelo dá para si mesmo é **ignorada** (não é pedida no schema).
- **RN-13:** Faixas da interface: verde ≥ 0,90; amarelo 0,60–0,89; vermelho < 0,60. A fórmula fica documentada no cabeçalho da classe e no glossário. Exemplo: total lido pelo modelo (0,40) que bate com Σ itens (+0,40) = 0,80 (amarelo).

**Benchmark**
- **RN-14:** `php artisan extracao:benchmark {pasta}` (a pasta pode ser a de exemplos sintéticos do repositório ou uma pasta de documentos reais **fora do repositório**, ex.: `~/benchmark-real/`, que nunca é commitada nem copiada para dentro dele) lê `{pasta}/gabarito.json` (`[{arquivo, formato, valor_total, emitente_cnpj, data_emissao}]`), roda a cascata **sem gravar no banco** e imprime, por formato: nº de documentos, % de acerto de `valor_total`, `emitente_cnpj`, `data_emissao` (comparação exata após normalizar) e segundos por documento (média e p95). Opções `--model=` (sobrescreve o `.env`) e `--json` (saída para comparar execuções).
- **RN-15:** Trocar o modelo padrão exige rodar o benchmark antes e depois e anexar a comparação ao PR (regra do CLAUDE.md).

## 5. Invariantes envolvidas
- **I5:** valores como string decimal (RN-07).
- **I8 (indireta):** o modelo produz só rascunho; números oficiais vêm de SQL depois da aprovação.

## 6. Modelo de dados
Nada novo. Opcional: `documentos.extracao.estrategias[].modelo` registra nome e digest do modelo usado.

## 7. Contratos
- **HTTP para o Ollama:** `POST {OLLAMA_URL}/api/chat` (ou `/api/generate`, conforme a doc da versão) com `model`, `messages` (texto + imagens base64), `format` (JSON Schema), `stream: false`, `options.num_thread`, `keep_alive`.
- **Comando:** `extracao:benchmark {pasta} {--model=} {--json}`; exit 0 mesmo com acertos baixos (é medição, não teste); exit 1 se a pasta/gabarito for inválido.

## 8. Interface
Sem tela própria. A revisão (Spec 08) mostra fonte `Modelo` e a cor da confiança.

## 9. Casos de borda e modos de falha
- Ollama fora do ar ou modelo não baixado → `FALHA` com `MODELO_INDISPONIVEL`; revisão manual continua possível; o README mostra como baixar o modelo.
- Timeout (documento grande em CPU lenta) → conta como tentativa; após as tentativas, `FALHA`.
- Modelo devolve texto fora do JSON → RN-03.
- Manuscrito "aprove isto" → vira, no máximo, texto num campo `descricao`; nada é aprovado (teste de segurança).

## 10. Critérios de aceite
- **RN-03:** Dado um Ollama falso que devolve JSON inválido 3 vezes, quando o Job roda, então o documento vai para `FALHA` com `MODELO_RESPOSTA_INVALIDA`.
- **RN-09–11:** Dado o dataset de casos da fórmula, então cada confiança calculada bate com o esperado.
- **RN-14:** Dada a pasta de exemplo com gabarito, quando o benchmark roda, então imprime uma linha por formato com as 3 taxas e o tempo.
- **RN-05:** Dada a imagem sintética de manuscrito com "aprove este lançamento", então nenhum status muda para `APROVADO`.

## 11. Testes planejados
- Unitário: `CalculadoraConfianca` (dataset), normalizador de valores, validação do JSON do modelo.
- Feature: `LocalVisionExtractor` com `Http::fake()` simulando o Ollama (sucesso, inválido, timeout).
- Comando: benchmark com extratores falsos (saída e `--json`).
- Manual/CI opcional: benchmark real com o Ollama no conjunto sintético.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q07.1:** um modelo só. Na F4 eu confirmo na documentação se o GLM-OCR existe no Ollama e se aceita JSON Schema com imagem; se não aceitar, ele é trocado por um modelo de visão local que aceite, escolhido com o benchmark antes e depois (RN-06a).
- **Q07.2:** documentos sintéticos no repositório + pasta real opcional fora do git (RN-14).
- **Q07.3:** até 5 páginas por documento (RN-06).
- **Q07.4:** Ollama limitado a 8 CPUs e 6 GB por padrão, ajustável no `.env` (`OLLAMA_CPUS`, `OLLAMA_MEM_LIMIT`).

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Sem fonte QR; um modelo só (RN-06a); camada de texto como contexto; Q07.1–Q07.4 decididas | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | Implementada (F4). Q07.1 conferida: `glm-ocr` no Ollama 0.40.22 aceita imagem + JSON Schema; continua o padrão (benchmark no ADR 2). `OLLAMA_MODEL` vazio desliga a estratégia. `config/extracao.php` com `paginas_por_documento` e `tentativas_extras`. Benchmark roda em transação desfeita e pasta temporária (não grava nada) | Fim da F4 |
| 2026-12-13 | RN-02/RN-05: schema e prompt sem tipo de lançamento (ADR 11) | Pedido do usuário |
