# Glossário

Termos do domínio usados no código, nas specs e nas telas. No código, os nomes ficam em português sem acento (`Lancamento`, `Item`).

| Termo | O que é | Exemplo |
|---|---|---|
| **Item** | O que se controla: qualquer coisa com custos e/ou retornos. Não é o mesmo que usuário nem que "item da nota". Ver [ADR 12](adr/0012-controle-financeiro-por-item.md). | Cartão de crédito, curso de inglês, carro |
| **Item da nota** | Uma linha do comprovante fiscal (produto ou serviço), lida pela extração. Sempre escrito "item da nota" para não confundir com **Item**. | "2 × café R$ 7,00" |
| **Pessoa física / jurídica** | Quem usa a instalação: uma pessoa (finanças da casa) ou uma empresa. Uma instalação = um controle financeiro; nada no sistema muda entre PF e PJ. | |
| ~~**Funcionário**~~ | Termo antigo (até a F5), substituído por **Item**. | |
| **Usuário** | Pessoa que opera o sistema, com um papel: `admin`, `revisor` ou `consulta`. | A própria pessoa (PF) ou o dono da empresa (admin) |
| **Papel** | O que um usuário pode fazer. Matriz completa na [Spec 01](specs/01-autenticacao-e-papeis.md). | Revisor aprova; consulta só lê |
| **Tipo de lançamento** | Categoria criada pelo usuário, com uma **direção**. Só a pessoa escolhe, no cadastro do lançamento. Extração e modelo não classificam tipo. | "Mensalidade" (custo), "Reembolso" (retorno) |
| **Direção** | `CUSTO` (dinheiro que saiu por causa do item, também chamado de gasto) ou `RETORNO` (dinheiro que o item trouxe). | Anuidade do cartão (custo), cashback (retorno) |
| **Lançamento** | Um valor de custo ou retorno de **um** item, com data de competência e status. | R$ 450,00 de mensalidade do curso em março |
| **Rascunho** | Lançamento proposto (`RASCUNHO`), ainda não conta nos relatórios. Ver [ADR 1](adr/0001-proposta-vs-fato.md). | Salvo no formulário depois da extração |
| **Aprovado** | Lançamento conferido por uma pessoa (`APROVADO`). Só ele entra nos relatórios. | |
| **Desaprovar** | Admin volta um aprovado para rascunho, só em mês aberto. | Valor digitado errado ontem |
| **Idempotência** | Mandar o mesmo pedido duas vezes tem o mesmo efeito de mandar uma. Com a mesma `idempotency_key`, o segundo envio devolve o lançamento já criado. | Reenvio depois de uma queda de rede |
| ~~**Rateio**~~ | Termo antigo (até a F5): divisão de um lançamento entre funcionários. Saiu com o ADR 12; para dividir um valor, cadastre dois lançamentos. | |
| **Competência** | O mês ao qual o valor pertence, que pode ser diferente do mês em que foi pago. Base padrão dos relatórios. | Fatura de março paga em 5 de abril → competência março |
| **Data de pagamento** | Quando o dinheiro saiu ou entrou de fato. | 5 de abril |
| **Mês fechado** | Mês congelado pelo admin: nada com competência nele muda. Ver Spec 10. | |
| **Snapshot** | Cópia completa do relatório no momento do fechamento, com um **hash** (impressão digital) para provar que não mudou. | |
| **Ajuste** | Lançamento novo, no mês corrente, que corrige um lançamento de mês fechado pela diferença (pode ser negativo). | Original R$ 500, correto R$ 450 → ajuste de −R$ 50 |
| **ROI** | Retorno sobre investimento: (retorno − investimento) ÷ investimento. Sem investimento, é `null` (exibido "—"). | Curso custou 1.000, trouxe 1.250 → ROI 25%; cartão só com gastos → ROI −100% |
| **Documento** | Arquivo de comprovante (XML, PDF, foto). Entra **depois** do tipo; a extração sugere campos e o arquivo fica ao lado. Não tem tipo próprio. Ver [ADR 11](adr/0011-documento-anexo-do-lancamento.md). | Cupom fiscal no cadastro de um custo |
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
| **Lacuna** | Pergunta que o cliente MCP não conseguiu responder com as tools. Registrada para mostrar o que falta no MCP (por exemplo, uma tool nova). | |
| **Masker** | Componente que troca CPF/CNPJ válidos por `[CPF]`/`[CNPJ]` em logs e respostas MCP. | |
| **Invariante** | Regra que nunca pode ser quebrada (I1 a I10, [Spec 00](specs/00-visao-geral.md)). | Todo lançamento pertence a um item |
