# ADR 9: Por que não usar MarkItDown

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-13 (escrito na F6) |
| Specs | 06, 07, 12, 15 |

## Contexto

O **MarkItDown** (Microsoft) converte arquivos (PDF, Office, imagens, HTML) em Markdown. Ele é muito usado para alimentar modelos de linguagem: converte o documento em texto e manda o texto para o modelo ou para um índice de RAG.

O sistema lida com comprovantes (XML de NF-e, PDF de DANFE, foto de cupom) e tem um MCP. A pergunta é natural: o MarkItDown deveria converter os comprovantes, para a extração ou para o MCP?

## Decisão

**Não usar o MarkItDown na v1** (PROMPT, seção 2, "Fora do escopo"). Cada necessidade já tem uma solução mais precisa:

| Necessidade | Como é resolvida | Onde |
|---|---|---|
| Ler o XML da NF-e | Parser de XML, campo a campo, com DV da chave de acesso | Spec 06, `NfeXmlExtractor` |
| Ler o PDF com texto | `pdftotext -layout` e `-bbox-layout` (Poppler, já no container): texto **com coordenadas** de cada palavra | Spec 06, `PdfTextLayerExtractor` |
| Ler foto ou PDF escaneado | Modelo de visão local (Ollama), com JSON de saída validado | Spec 07, `LocalVisionExtractor` |
| Mostrar a página ao revisor | Imagem por página gerada no backend | Spec 08 |
| Responder perguntas pelo MCP | Tools que leem **campos** e **somas em SQL**, nunca o texto do documento | Spec 12, ADR 5 |

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| **MarkItDown na extração** | Ele devolve Markdown "corrido": perde as **coordenadas** de cada palavra, que a tela de revisão usa para destacar o valor na página (Spec 08). Para XML de NF-e, o parser lê o campo exato; converter para Markdown e procurar de novo seria um passo a mais com mais chance de erro. Também traria um runtime Python e suas dependências para o container. |
| **MarkItDown para o MCP** (mandar o documento convertido ao modelo) | Quebra a minimização do MCP: o texto do comprovante tem CPF, endereço e dados de terceiros (Spec 11 RN-08). Quebra também a I8: números respondidos devem vir de SQL, não de o modelo ler um texto. E o texto de documento é **dado, nunca instrução**: dar o documento inteiro ao modelo abre a porta para injeção de prompt. |
| **MarkItDown para um RAG futuro** | O RAG está adiado (Spec 15, ADR 6). Se for criado, a decisão de como transformar documentos em texto volta a ser tomada com os dados de `mcp_lacunas` na mão. |

## Consequências

- Menos uma dependência (e menos um runtime) no container do backend.
- A extração continua determinística primeiro (ADR 4). O texto do PDF vem com coordenadas, então o destaque no visualizador funciona.
- O MCP nunca vê o conteúdo dos comprovantes: só campos escolhidos e números do banco (ADR 3, ADR 5).
- Se um formato novo aparecer (ex.: planilha de fatura do cartão), a decisão é revista **para aquele formato**, com spec própria.
