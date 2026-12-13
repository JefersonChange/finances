# ADR 2: Modelo de visão local, em CPU, via Ollama

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-13 |
| Specs | 07 (e 06, 05) |

## Contexto
Fotos de cupom, scans e recibos manuscritos não têm texto digital. Só um modelo de visão consegue ler esses documentos. O PROMPT impõe três restrições:
- **nenhuma API de IA externa paga** e nenhum dado de comprovante saindo da máquina;
- **sem GPU** (o projeto roda num computador comum);
- **a confiança vem de regras**, nunca da autoavaliação do modelo.

A Q07.1 pediu um modelo só, que leia a imagem e devolva o JSON direto, sem um segundo modelo para estruturar texto. Pediu também que, antes de implementar, se confirmasse que o modelo escolhido aceita saída estruturada com imagem.

## Decisão
1. **Ollama** como servidor de modelos, num container próprio do projeto:
   - porta `11435` no host, para não colidir com outros Ollama da máquina;
   - limitado por padrão a 8 CPUs e 6 GB (`OLLAMA_CPUS`, `OLLAMA_MEM_LIMIT`).
2. **Modelo padrão `glm-ocr`**, com 0,9 B de parâmetros, F16 e cerca de 2,7 GB. Foi conferido em 2026-12-13 no Ollama 0.40.22:
   - `ollama show` lista as capacidades `vision`;
   - `POST /api/chat` com `format` = JSON Schema e uma imagem devolveu JSON válido no formato pedido.
3. **`LocalVisionExtractor`** é a última estratégia da cascata ([ADR 4](0004-extracao-em-cascata.md)):
   - envia até 5 páginas normalizadas (lado maior de 2000 px) com um prompt fixo e versionado (`VERSAO_PROMPT`);
   - o prompt diz que a imagem é **dado a transcrever**;
   - o schema **não pede confiança**;
   - uma resposta fora do schema ganha até 2 novas tentativas; depois disso, `MODELO_RESPOSTA_INVALIDA`;
   - Ollama fora do ar ou modelo não baixado geram `MODELO_INDISPONIVEL`, e a revisão manual continua possível.
4. **Só dentro do Job `ExtrairDocumento`**, na fila `extracao`:
   - 1 worker e 300 s de timeout, numa conexão própria com `retry_after` de 330 s;
   - o modelo em CPU usa quase todos os núcleos, e duas extrações ao mesmo tempo deixariam a API lenta e ainda terminariam mais tarde.
5. **Benchmark obrigatório** para trocar de modelo:
   - comando: `php artisan extracao:benchmark {pasta} [--model=] [--json]`;
   - ele não grava no banco;
   - há um conjunto sintético em `backend/tests/fixtures/benchmark/`, e documentos reais ficam fora do repositório.

## Medição (conjunto sintético, 2026-12-13)
`OLLAMA_NUM_THREAD=6`, container com 8 CPUs, sem GPU:

| Formato | Docs | valor_total | emitente_cnpj | data_emissao | s/doc (média) | s/doc (p95) |
|---|---|---|---|---|---|---|
| IMAGEM (modelo, 1ª execução: inclui carregar o modelo) | 2 | 100% | 100% | 100% | 14,77 | 15,03 |
| IMAGEM (modelo já carregado, `keep_alive`) | 2 | 100% | 100% | 100% | 4,44 | 4,63 |
| NFE_XML | 1 | 100% | 100% | 100% | 0,19 | 0,19 |
| PDF (texto) | 1 | 100% | 100% | 100% | 0,32 | 0,32 |

Os cupons sintéticos têm texto digitado numa imagem limpa, então são mais fáceis que uma foto real. Os números provam que o caminho funciona e dão a ordem de grandeza do tempo: com o modelo carregado, ele é cerca de 20 vezes mais lento que o XML; a primeira chamada depois de 10 min sem uso paga também o carregamento (`OLLAMA_KEEP_ALIVE`). Para medir qualidade de verdade, rode o benchmark numa pasta real fora do git.

## Alternativas consideradas
- **APIs de visão pagas (nuvem):** são mais precisas, mas foram proibidas pelo PROMPT por custo variável e porque os comprovantes sairiam da máquina.
- **Tesseract (OCR clássico) + regras:** é leve, mas devolve só texto solto. Ainda faltaria estruturar os campos, ou seja, um segundo modelo ou muitas expressões regulares frágeis. A Q07.1 pediu um modelo só.
- **Modelos de visão maiores** (ex.: Qwen2.5-VL 7B, Llama 3.2 Vision 11B): devem ler melhor fotos difíceis, mas em CPU levariam minutos por página e ocupariam de 6 a 10 GB de RAM. Podem ser avaliados com o benchmark (`--model=`) quando houver documentos reais para comparar.
- **Pedir ao modelo a própria confiança:** a nota não é calibrada, e um campo inventado pode vir com "0,99". A confiança vem das validações cruzadas da `CalculadoraConfianca`.

## Consequências
- Custo zero por documento, e nenhum dado sai da máquina.
- Uma foto leva de 5 a 30 s para chegar à revisão, conforme o modelo já esteja carregado ou não. Por isso existe a fila com status ao vivo.
- `OLLAMA_MODEL` vazio desliga a estratégia: fotos vão direto para revisão manual. Os testes usam isso e simulam o Ollama com `Http::fake()`.
- Trocar o modelo é uma linha no `.env`, mas exige anexar o benchmark de antes e depois ao PR (CLAUDE.md).
