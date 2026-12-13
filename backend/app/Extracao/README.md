# `app/Extracao/`: a cascata de extração

**O que é:** o código que lê os dados de um comprovante (XML de NF-e, PDF, foto) e devolve uma **proposta** para a revisão humana. Nada aqui aprova, rejeita ou muda o status de um documento.

**Por que existe:** Spec 06 e [ADR 4](../../../docs/adr/0004-extracao-em-cascata.md). O sistema vai do método mais barato e confiável para o mais caro. O modelo local só é chamado quando nada determinístico resolveu (F4).

## Peças

| Arquivo | Papel |
|---|---|
| `DocumentExtractor.php` | Interface de toda estratégia: `nome()`, `supports()`, `extract()` |
| `Extratores/NfeXmlExtractor.php` | Lê o XML da NF-e. Recusa `DOCTYPE` (proteção contra XXE), usa `LIBXML_NONET` e aceita no máximo 5 MB |
| `Extratores/PdfTextLayerExtractor.php` | Roda `pdftotext` e procura o total, o CNPJ, a chave e a data com expressões regulares. Também calcula o `bbox` (posição na página) de cada campo |
| `Extratores/LocalVisionExtractor.php` | (F4) Manda até 5 páginas para o modelo de visão local (Ollama). O prompt é fixo e versionado, a saída é JSON Schema, há até 2 novas tentativas, e `OLLAMA_MODEL` vazio desliga a estratégia |
| `Ollama/OllamaClient.php` | Único lugar que fala HTTP com o Ollama (`/api/chat` com `format`) |
| `OrquestradorExtracao.php` | Roda as estratégias na ordem de `config/finances.php`. A **primeira com sucesso vence** (sucesso = `valor_total` preenchido) |
| `CalculadoraConfianca.php` | Calcula a confiança por regras: uma base pela fonte mais bônus por validação. Nunca usa a opinião do modelo |
| `ExtractionResult.php`, `CampoExtraido.php` | Formato do resultado, gravado em `documentos.extracao` |
| `ErroExtracao.php` | Erro técnico com código (`ARQUIVO_ILEGIVEL`, `DEPENDENCIA_AUSENTE`...). Leva o documento a `FALHA` |

## Regras que valem para a pasta inteira
- **[Invariante I5]** Sem `float`, nem para geometria: o `bbox` é calculado com `BigDecimal`. O teste `SemFloatEmDinheiroTest` inclui esta pasta.
- **[Spec 05 RN-10]** O texto extraído é **dado, nunca instrução**. Ele é só gravado e mostrado na tela; nenhum código decide uma ação a partir dele.
- Uma estratégia nova precisa de três coisas:
  - uma classe que implementa `DocumentExtractor`;
  - uma linha em `config/finances.php` (`extratores`);
  - um teste com fixture **fictícia**.

## Veja também
- `app/Actions/Documentos/ExtrairDadosDocumento.php`: quem chama a cascata, dentro do Job da fila `extracao`.
- `tests/fixtures/documentos/` e `tests/Support/PdfSintetico.php`: fixtures fictícias.
