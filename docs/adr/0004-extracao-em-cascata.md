# ADR 4: Extração em cascata, do mais confiável para o mais caro

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-13 |
| Specs | 05, 06, 07, 08 |

## Contexto
Os comprovantes chegam em três formas:
- **XML de NF-e:** dados estruturados e exatos.
- **PDF com camada de texto (DANFE):** o texto existe, mas a posição dos campos muda de emissor para emissor.
- **Foto ou PDF escaneado (cupom, recibo manuscrito):** não tem texto. Só um modelo de visão consegue ler.

O PROMPT (seção 6.4) pede que o modelo local só seja chamado quando nada determinístico resolver, e que a confiança venha de regras, não do modelo. O modelo roda em CPU e leva dezenas de segundos por página. O XML é lido em milissegundos.

Também havia, no PROMPT, uma estratégia por **QR Code** de NFC-e. Ela consultaria o portal da SEFAZ. O usuário decidiu que os dados vêm só do próprio documento, sem acessar nada externo (Q06.1).

## Decisão
1. **Cascata com "a primeira que tiver sucesso vence".** A ordem vem de `config/finances.php` (`extratores`):
   1. `NfeXmlExtractor`
   2. `PdfTextLayerExtractor`
   3. `LocalVisionExtractor` (F4)

   Cada estratégia diz se suporta o arquivo (`supports`). Ter sucesso significa ter `valor_total` preenchido. No primeiro sucesso a cascata para, e o resultado dessa estratégia é usado inteiro. As estratégias **não combinam campos**: uma mistura de fontes deixaria a confiança sem sentido.
2. **Sem sucesso**, a cascata não falha. O documento vai para revisão com o aviso `EXTRACAO_INCOMPLETA` e o resultado parcial da última estratégia que rodou. `FALHA` fica só para erro técnico:
   - arquivo ilegível;
   - XML que não é NF-e;
   - dependência ausente;
   - timeout;
   - chave de acesso duplicada.

   Antes da F4 nenhuma estratégia lê fotos. Por isso, nesta fase, uma foto vai para revisão manual com o formulário vazio.
3. **Sem QR Code e sem rede.** O `NfceQrCodeExtractor` sai da v1. Nenhum extrator acessa a internet:
   - o XML é lido com `LIBXML_NONET` e recusa `DOCTYPE`, o que protege contra XXE;
   - o PDF é lido pelo `pdftotext` do próprio container.
4. **Confiança por regras** (`CalculadoraConfianca`), em centésimos inteiros:
   - uma base pela fonte: XML 1,00, PDF 0,80, modelo 0,40;
   - bônus por validação: DV da chave, DV do CNPJ, Σ itens = total, data não futura;
   - uma validação que falha limita o campo a 0,30 e gera aviso.
5. **Tudo roda em Jobs.**
   - `NormalizarDocumento` usa a fila `default`. Ele gera as imagens das páginas e corrige a rotação EXIF.
   - `ExtrairDocumento` usa a fila `extracao`, com 1 worker, 300 s de limite e 2 tentativas. Uma extração lenta do modelo não atrasa o resto.
6. **A fila acompanha o status por polling** de 3 s, só dos documentos em processamento. O polling pausa quando a aba fica oculta e espera mais tempo depois de um erro de rede.
7. **O visualizador da revisão não usa pdf.js.** O backend já gera uma imagem por página na normalização (Spec 05 RN-06). O front desenha essa imagem num `<canvas>`, e o mesmo caminho serve para foto e PDF. Esta decisão muda a Spec 08 (seção 8) e a Spec 13 (RN-01 listava `pdfjs-dist`).

## Alternativas consideradas
- **Sempre chamar o modelo e usar as estratégias determinísticas só para conferir.** Seria mais simples de explicar, mas custaria dezenas de segundos por documento, inclusive para um XML que já tem tudo exato. Também contraria o PROMPT.
- **Combinar campos de várias estratégias** (ex.: total do PDF e CNPJ do modelo). Daria mais campos preenchidos, mas a confiança e a fonte de cada campo ficariam confusas para o revisor. A Q06.1 decidiu por "a primeira vence".
- **QR Code com consulta à SEFAZ.** Os dados seriam oficiais, mas o sistema passaria a depender de rede, dos portais estaduais e de captchas. Ficou fora da v1 por decisão do usuário.
- **WebSocket (Reverb) para o status em tempo real.** A resposta seria instantânea, mas exigiria mais um serviço e mais configuração. Com poucos usuários e documentos que levam segundos, o polling de 3 s basta.
- **pdf.js no navegador.** Daria texto selecionável e zoom vetorial. Em troca, acrescentaria cerca de 1 MB ao bundle e um segundo caminho de desenho só para PDF, e o navegador passaria a interpretar arquivos de terceiros. As imagens do backend já têm a resolução certa (lado maior de 2000 px) e são as mesmas que o modelo da F4 recebe.

## Consequências
- Um XML de NF-e chega à revisão em menos de um segundo, com confiança alta, e o modelo nunca é chamado para ele.
- Uma nova estratégia entra na cascata com duas mudanças: a classe que implementa `DocumentExtractor` e uma linha em `config/finances.php`.
- Antes da F4, uma foto vai para revisão manual. A F4 só acrescenta o `LocalVisionExtractor` no fim da lista.
- Uma DANFE em PDF com layout incomum pode não ter o total encontrado pelas expressões regulares. Nesse caso ela segue para o modelo (F4) ou para preenchimento manual. Os rótulos aceitos ficam em `PdfTextLayerExtractor::ROTULOS_TOTAL`.
- Os testes usam só fixtures fictícias:
  - `tests/fixtures/documentos/nfe-exemplo.xml`;
  - `tests/Support/PdfSintetico.php`, que gera PDFs com texto sem dependência nova.
