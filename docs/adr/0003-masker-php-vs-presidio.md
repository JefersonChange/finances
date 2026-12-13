# ADR 3: `SensitiveDataMasker` em PHP em vez do Microsoft Presidio

| Campo | Valor |
|---|---|
| Status | Aceito |
| Data | 2026-12-13 (escrito na F6) |
| Specs | 11, 12 |
| Invariantes | I9 |

## Contexto

O sistema guarda comprovantes (notas fiscais, recibos) e texto livre (descrição, observação, nome do item). Esses textos podem ter **CPF** e **CNPJ**: o do emitente da nota, o de quem recebeu um reembolso, um número colado numa observação.

Três saídas podem levar esses números para fora do sistema:

1. as respostas das tools do **MCP** (um modelo externo lê o JSON);
2. os **logs** da aplicação;
3. a **auditoria** e a tabela `mcp_lacunas`.

A Invariante I9 diz: nenhum CPF/CNPJ válido sai pelo MCP. É preciso um "masker" que troque esses números por um marcador.

O PROMPT cita o **Microsoft Presidio**, a ferramenta mais conhecida para isso.

## Decisão

1. **Masker em PHP, atrás de uma interface.** `interface PiiMasker { mask(string): string }`, com a implementação `SensitiveDataMasker` ligada no `AppServiceProvider`. Trocar a implementação é trocar uma linha.
2. **Regex + dígito verificador.** O masker acha candidatos com expressões regulares:
   - CPF: 11 dígitos, com ou sem `.`/`-`;
   - CNPJ: 12 posições `[0-9A-Z]` + 2 dígitos de DV, com ou sem `.`/`/`/`-`, inclusive o CNPJ alfanumérico (e em minúsculas).

   Ele só troca o candidato se o **DV conferir**, com as mesmas contas de `App\Support\Cpf` e `ValidacoesFiscais`. Um código de barras, um número de pedido ou um valor que só **parece** um documento fica intacto.
3. **Fronteira, não espaço.** O candidato não pode estar colado em outro dígito (nem em letra, no CNPJ). Assim um pedaço da chave de acesso de 44 dígitos não vira CPF, e um CPF dentro de uma URL ou de um JSON continua sendo achado.
4. **Formato fixo:** `[CPF]` e `[CNPJ]` (Q11.1). A máscara parcial (`***.456.789-**`) fica só na tela.
5. **Onde é aplicado:**
   - toda saída de tool MCP, no fim, sobre o JSON já serializado (`FerramentaMcp`);
   - todo canal de log (processor do Monolog, ligado em laço em `config/logging.php`);
   - `properties` da auditoria (`RegistrarAuditoria`);
   - `mcp_lacunas.pergunta` e `contexto`, antes do INSERT.
6. **Na dúvida, nada sai.** Se o masker falhar:
   - o MCP responde um erro genérico;
   - o log troca a mensagem por `[falha ao mascarar]`.
7. **Minimização na origem.** Antes do masker, os `Mcp*Resource` já escolhem só os campos necessários. Sem `observacao`, sem texto extraído, sem nome do arquivo.
8. **[Decisão] Nomes de pessoas não são detectados.** Ver Consequências.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| **Microsoft Presidio** | É um serviço Python com modelos de NER (spaCy). Precisaria de mais um container e de centenas de MB de modelo, e de uma chamada de rede a cada log e a cada resposta do MCP. Em português, o NER erra muito em nomes e não conhece o DV de CPF/CNPJ (mascara número de pedido, deixa passar CNPJ alfanumérico). Fora do escopo da v1 (PROMPT, seção 2). |
| **Só regex, sem conferir o DV** | Apagaria valores, códigos de barras e números de pedido com 11 ou 14 dígitos. Para o modelo, um relatório com os números trocados por `[CPF]` fica inútil. |
| **Mascarar campo a campo nos Resources** | Fácil de esquecer um campo novo. Mascarar o JSON inteiro no fim pega até o campo que ninguém lembrou. Os Resources continuam fazendo a minimização. |
| **Pseudônimos de pessoas no MCP** (Q11.2) | Fazia sentido quando o sistema cadastrava funcionários. Desde o [ADR 12](0012-controle-financeiro-por-item.md) os itens são coisas (cartão, curso, carro) e não têm CPF. |

## Consequências

- **Rápido e sem dependência:** duas regex compiladas uma vez; 100 KB mascarados em bem menos de 50 ms (Spec 11 RN-09, testado no Pest). Nada de container nem de rede.
- **Falso positivo aceito:** um telefone de 11 dígitos que por acaso tenha DV válido vira `[CPF]`. É raro, e o erro é para o lado seguro.
- **Limitação aceita: nomes de pessoas em texto livre passam.** Um nome digitado na descrição, na observação ou no nome do item não é detectado. Reduzem o risco:
  1. o MCP só devolve campos escolhidos (`Mcp*Resource`), sem texto de documentos;
  2. o sistema não cadastra pessoas (ADR 12);
  3. a tela de item pede para evitar dados pessoais no nome (Spec 02 RN-07).
- **Logs continuam úteis:** a exceção no contexto do log vira o texto dela (mensagem + stack trace) já mascarado.
- **Troca futura:** se um dia for preciso detectar nomes, um masker com NER implementa a mesma interface. Os testes de contrato do MCP (snapshot sem CPF/CNPJ) continuam valendo.

Ver também: `backend/app/Privacidade/`, `backend/tests/Unit/SensitiveDataMaskerTest.php`, `backend/tests/Feature/Mcp/SnapshotMcpTest.php`.
