# Glossário

Termos do domínio usados no código, nas specs e nas telas. No código, os nomes ficam em português sem acento (`Lancamento`, `Rateio`).

| Termo | O que é | Exemplo |
|---|---|---|
| **Funcionário** | Pessoa cujo custo e retorno o sistema acompanha. Não é o mesmo que usuário. | Ana, vendedora |
| **Usuário** | Pessoa que opera o sistema, com um papel: `admin`, `revisor` ou `consulta`. | O dono da empresa (admin) |
| **Papel** | O que um usuário pode fazer. Matriz completa na [Spec 01](specs/01-autenticacao-e-papeis.md). | Revisor aprova; consulta só lê |
| **Tipo de lançamento** | Categoria criada pelo usuário, com uma **direção**. Só a pessoa escolhe, no cadastro do lançamento. Extração e modelo não classificam tipo. | "Salário" (custo), "Vendas" (retorno) |
| **Direção** | `CUSTO` (dinheiro investido no funcionário) ou `RETORNO` (dinheiro que ele trouxe). | |
| **Lançamento** | Um valor de custo ou retorno, com data de competência e status. | R$ 3.000,00 de salário em março |
| **Rascunho** | Lançamento proposto (`RASCUNHO`), ainda não conta nos relatórios. Ver [ADR 1](adr/0001-proposta-vs-fato.md). | Digitado no formulário, com ou sem anexo |
| **Aprovado** | Lançamento conferido por uma pessoa (`APROVADO`). Só ele entra nos relatórios. | |
| **Desaprovar** | Admin volta um aprovado para rascunho, só em mês aberto. | Valor digitado errado ontem |
| **Idempotência** | Mandar o mesmo pedido duas vezes tem o mesmo efeito de mandar uma. Com a mesma `idempotency_key`, o segundo envio devolve o lançamento já criado. | Reenvio depois de uma queda de rede |
| **Rateio** | Divisão de um lançamento entre funcionários, em percentuais que somam 100. | Curso de R$ 1.000: 70% Ana, 30% Bruno |
| **Parte do rateio** | O valor em reais que cabe a cada funcionário: valor × percentual, com a sobra de centavos na maior parte. Calculada na view `partes_rateio`. | R$ 10,00 em 3 partes → 3,34 + 3,33 + 3,33 |
| **Competência** | O mês ao qual o valor pertence, que pode ser diferente do mês em que foi pago. Base padrão dos relatórios. | Salário de março pago em 5 de abril → competência março |
| **Data de pagamento** | Quando o dinheiro saiu ou entrou de fato. | 5 de abril |
| **Mês fechado** | Mês congelado pelo admin: nada com competência nele muda. Ver Spec 10. | |
| **Snapshot** | Cópia completa do relatório no momento do fechamento, com um **hash** (impressão digital) para provar que não mudou. | |
| **Ajuste** | Lançamento novo, no mês corrente, que corrige um lançamento de mês fechado pela diferença (pode ser negativo). | Original R$ 500, correto R$ 450 → ajuste de −R$ 50 |
| **Recorrência** | Valor que se repete todo mês e gera rascunhos sozinho. | Salário de R$ 3.000 no dia 5 |
| **ROI** | Retorno sobre investimento: (retorno − investimento) ÷ investimento. Sem investimento, é `null` (exibido "—"). | Investiu 1.000, trouxe 1.250 → ROI 25% |
| **Documento** | Arquivo de comprovante **anexado a um lançamento** (XML, PDF, foto). Não tem tipo próprio. Ver [ADR 11](adr/0011-documento-anexo-do-lancamento.md). | Cupom fiscal fotografado no cadastro de um gasto |
| **NF-e** | Nota fiscal eletrônica de produtos (modelo 55), com XML oficial. | |
| **NFC-e** | Nota fiscal de consumidor (modelo 65), o "cupom" de loja. | |
| **NFS-e** | Nota fiscal de serviço. Na v1, lida só por texto/modelo. | |
| **Chave de acesso** | Número de 44 dígitos que identifica uma nota fiscal. Os últimos dígitos são um **DV**. | |
| **DV (dígito verificador)** | Dígito calculado a partir dos outros, para detectar erro de digitação. CPF, CNPJ e chave de acesso têm DV. | |
| **CNPJ alfanumérico** | Novo formato de CNPJ com letras nas 12 primeiras posições; os 2 DVs continuam numéricos. | |
| **Extração** | Leitura automática dos campos de um documento, em **cascata**: XML → texto do PDF → modelo local. | |
| **Confiança** | Nota de 0 a 1 de cada campo extraído, calculada por regras (fonte + validações), nunca pela opinião do modelo. | Verde ≥ 0,9 |
| **bbox** | Retângulo onde um campo foi encontrado na página, em coordenadas de 0 a 1. | Destaca o total na imagem |
| **Revisão lado a lado** | Tela para **conferir o anexo**: documento à esquerda, dados fiscais extraídos à direita; tipo do lançamento só leitura. Spec 08. | |
| **Lock otimista** | Proteção contra dois revisores salvando o mesmo documento: quem salvar com versão antiga recebe 409. | |
| **MCP** | Model Context Protocol: padrão para um modelo de IA externo usar "ferramentas" (tools) de um sistema. | Claude.ai perguntando o ROI do mês |
| **Lacuna** | Pergunta que o cliente MCP não conseguiu responder com as tools. Registrada para orientar o RAG futuro. | |
| **Pseudônimo** | Nome de exibição no MCP: primeiro nome + id. | `Ana (#12)` |
| **Masker** | Componente que troca CPF/CNPJ válidos por `[CPF]`/`[CNPJ]` em logs e respostas MCP. | |
| **Invariante** | Regra que nunca pode ser quebrada (I1 a I10, [Spec 00](specs/00-visao-geral.md)). | Rateio soma 100 |
