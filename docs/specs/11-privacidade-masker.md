# Spec 11: Privacidade — `PiiMasker` e `SensitiveDataMasker`

| Campo | Valor |
|---|---|
| Status | Implementada |
| Fase | F6 (masker completo); F1 já usa a interface nos logs com implementação básica |
| Depende de | Spec 06 (`ValidacoesFiscais`) |
| ADRs relacionados | ADR 3 (masker em PHP em vez do Presidio) |

## 1. Objetivo
Impedir que CPFs e CNPJs saiam do sistema pelo MCP, pelos logs ou pela auditoria, sem apagar por engano valores e códigos de produto que só parecem documentos.

## 2. Escopo
- **Dentro:** interface `PiiMasker`, implementação `SensitiveDataMasker`, registro no container, processor do Monolog, uso no MCP, na auditoria e em `mcp_lacunas`, regra de minimização (`Mcp*Resource`).
- **Fora:** detecção de nomes de pessoas, endereços e dados bancários em texto livre (ver RN-07), Microsoft Presidio.

## 3. Atores e permissões
Não se aplica (componente interno).

## 4. Regras de negócio
- **RN-01:** `interface PiiMasker { public function mask(string $text): string; }`, ligada a `SensitiveDataMasker` no `AppServiceProvider` (troca futura = trocar uma linha).
- **RN-02:** Detecta candidatos a **CPF** (11 dígitos, com ou sem `.`/`-`) e **CNPJ** (14 posições, numérico ou alfanumérico `[0-9A-Z]{12}[0-9]{2}`, com ou sem `.`/`/`/`-`), limitados por fronteira (não pega pedaço de número maior).
- **RN-03:** Só mascara candidato com **DV válido** (mesmas funções de `ValidacoesFiscais`, Spec 06). Sequências inválidas (ex.: código de barras, valor) ficam intactas.
- **RN-04:** Formato da máscara: `[CPF]` e `[CNPJ]` (Q11.1).
- **RN-05:** CNPJ alfanumérico: aceito em maiúsculas; minúsculas também são detectadas e mascaradas.
- **RN-06:** Aplicação obrigatória: (a) toda saída das tools MCP (no fim do `handle`, sobre o JSON serializado); (b) logs, via processor do Monolog registrado em todos os canais; (c) `mcp_lacunas.pergunta`; (d) `properties` da auditoria.
- **RN-07:** [Decisão] O masker **não detecta nomes de pessoas em geral** em texto livre. Motivo: detectar nomes quaisquer exige um modelo de NER (o Presidio), que é pesado e erra muito em português. O risco fica menor porque: (1) o MCP devolve só campos escolhidos (`Mcp*Resource`), sem texto de documentos; (2) desde o [ADR 12](../adr/0012-controle-financeiro-por-item.md) o sistema não cadastra pessoas: os itens são coisas (cartão, curso, carro) e não têm CPF; (3) a tela de item pede para evitar dados pessoais no nome (Spec 02 RN-07). Limitação aceita: um nome de pessoa digitado em `descricao`, `observacao` ou no nome do item não é detectado. Ver ADR 3.
- **RN-08:** Minimização na origem: `Mcp*Resource` nunca inclui `cpf`, endereço, dados bancários, `texto_extraido` nem `observacao`.
- **RN-09:** Desempenho: mascarar 100 KB de texto em menos de 50 ms (uma regex por tipo, compilada uma vez).

## 5. Invariantes envolvidas
- **I9:** RN-03, RN-06(a), RN-08 + teste de contrato (snapshot) na Spec 12.

## 6. Modelo de dados
Nenhum.

## 7. Contratos
- PHP: `App\Privacidade\PiiMasker::mask(string): string`, implementada por `App\Privacidade\SensitiveDataMasker`. Processor `App\Logging\MascararPiiProcessor`, ligado a **todos** os canais em `config/logging.php` (`tap` aplicado em laço, para canais novos já nascerem mascarados).

## 8. Interface
Nenhuma.

## 9. Casos de borda e modos de falha
- CPF dentro de URL ou de JSON escapado → ainda é detectado (fronteiras não dependem de espaço).
- Número com 11 dígitos e DV válido que **não** é CPF (ex.: telefone com DDD) → é mascarado; aceito como falso positivo (é raro e o erro é para o lado seguro).
- Masker lança exceção → no MCP, a resposta vira erro genérico (nunca sai texto sem máscara); em log, a mensagem é substituída por "[falha ao mascarar]".

## 10. Critérios de aceite
- **RN-03:** Dado "CPF 526.018.159-06 e pedido 12345678901", quando mascarado, então "CPF [CPF] e pedido 12345678901" (o segundo tem DV inválido). *(Os números deste exemplo foram gerados aleatoriamente para teste; nos testes de verdade eles são gerados por uma fábrica com DV válido.)*
- **RN-05:** Dado um CNPJ alfanumérico fictício com DV válido, então vira `[CNPJ]`; com um DV trocado, fica igual.
- **RN-06(b):** Dado um log com CPF válido, quando gravado, então o arquivo de log não contém os dígitos.
- **RN-09:** Dado texto de 100 KB, então mascara em < 50 ms.

## 11. Testes planejados
- Unitário: dataset de CPFs/CNPJs válidos (gerados), inválidos, formatados, colados em outros números, alfanuméricos, minúsculos.
- Feature: log mascarado; auditoria mascarada; `mcp_lacunas` mascarada.
- Benchmark simples (RN-09) no Pest.

## 12. Perguntas em aberto
Nenhuma. Decisões tomadas:
- **Q11.1:** `[CPF]`/`[CNPJ]` nas saídas MCP e nos logs; a máscara parcial fica só na tela, para quem não é admin.
- **Q11.2:** ~~pseudônimos no MCP~~ sem efeito desde o ADR 12: não há mais funcionários, e o item sai pelo nome (Spec 12).

## 13. Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-12 | Criação | Fase S |
| 2026-12-12 | Q11.1 decidida; Q11.2: pseudônimos no MCP, RN-07 reescrita | Respostas do usuário |
| 2026-12-12 | Status → Aprovada | Aprovação explícita do usuário |
| 2026-12-13 | RN-07 e Q11.2 revistas: sem funcionários, sem pseudônimos (ADR 12). O masker continua igual: CPF/CNPJ aparecem em comprovantes e textos livres | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Status → Aprovada (mudança de escopo, ADR 12) | Aprovação explícita do usuário |
| 2026-12-13 | Status → Implementada (F6). Exceção no contexto do log vira o texto dela (com stack trace) mascarado, para o log continuar útil. ADR 3 escrito | Fase F6 |
