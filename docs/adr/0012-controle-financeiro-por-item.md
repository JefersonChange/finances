# ADR 12: Controle financeiro por item, em vez de por funcionário

| Campo | Valor |
|---|---|
| Status | Aceito (specs aprovadas em 2026-12-13) |
| Data | 2026-12-13 |
| Specs | 00, 01, 02, 04, 10, 11, 12, 13, 14 |

## Contexto

Até a F5, o sistema respondia a uma pergunta de RH: **quanto cada funcionário custa e quanto traz de retorno**. Para isso ele cadastrava funcionários (com CPF cifrado, cargo e datas de admissão e desligamento) e dividia cada lançamento entre funcionários por percentuais (o **rateio**, que precisava somar 100%).

O usuário quer usar o mesmo sistema para controlar **qualquer coisa que tenha gastos e retornos**, por exemplo:

| Item | Custos | Retornos |
|---|---|---|
| Cartão de crédito | anuidade, juros, fatura | cashback, pontos convertidos |
| Curso de inglês | mensalidade, material | reembolso da empresa, aumento de salário |
| Carro | combustível, seguro, IPVA | venda, corridas de aplicativo |
| Contrato com cliente (PJ) | horas, ferramentas | faturamento |

O controle pode ser de uma **pessoa física** (finanças da casa) ou de uma **pessoa jurídica** (finanças da empresa). O resto do sistema (comprovante anexado, extração, aprovação humana, relatórios em SQL e fechamento de mês) continua servindo sem mudança de ideia.

## Decisão

1. **"Funcionário" vira "Item".** Um item tem só `nome` (único, sem diferenciar maiúscula ou acento), `descricao` e `ativo` (Spec 02). Ele não guarda CPF, CNPJ, cargo nem datas.
2. **Uma instalação = um controle financeiro**, de uma pessoa física **ou** de uma empresa. Não há cadastro de titular. Nada no modelo de dados depende de ser PF ou PJ (Spec 00 Q00.1).
3. **Um item por lançamento.** O rateio sai: `lancamentos.item_id` é obrigatório. Para dividir um valor entre dois itens, cadastram-se dois lançamentos (Spec 04 RN-07).
4. **Invariantes:** a I3 passa a ser "todo lançamento pertence a exatamente um item", garantida por `NOT NULL` + FK no banco, pela Action e por teste. A I4 ("aprovado tem rateio") é **retirada**; o número fica reservado para não renumerar I5 a I10, que aparecem em código e testes.
5. **O item não tem direção.** O mesmo item recebe custos e retornos; quem classifica o movimento de dinheiro é o **tipo do lançamento** (Spec 03), escolhido só pelo humano (ADR 11). **Atualização 2026-12-17 ([ADR 13](0013-grupo-opcional-do-item.md)):** o item pode ter um grupo opcional. Isso não substitui o tipo do lançamento.
6. **Aprovação humana, papéis e fechamento continuam iguais** (ADR 1, ADR 7, ADR 11). Uma pessoa física usa só o papel `admin`. Uma empresa pode usar `revisor` e `consulta`.
7. **Relatórios por item:** investimento, retorno, saldo e ROI por item e por mês; o valor conta inteiro, sem partes de rateio (Spec 10).
8. **MCP:** `listar_funcionarios` → `listar_itens`, `resumo_funcionario` → `resumo_item`, e `item_id` passa a ser obrigatório para criar rascunho. Os pseudônimos de funcionário saem, porque o item não é uma pessoa (Spec 12). O `PiiMasker` continua: comprovantes e textos livres podem ter CPF/CNPJ (Spec 11).
9. **Nome "item" e "item da nota".** A palavra "item" passa a ter dois sentidos:
   - **Item:** o que se controla (tabela `itens`, classe `Item`).
   - **Item da nota:** uma linha do comprovante fiscal (`ExtractionResult.itens[]`).

   Nas telas, nas specs e nos comentários, a linha da nota é sempre chamada de **"item da nota"**. No código novo, use `itensNota` ou `itens_nota` para as linhas da nota. O campo `itens[]` do JSON de extração já existe e não é renomeado, para não quebrar o schema do modelo; o comentário dele aponta para este ADR.
10. **Saída das tabelas antigas** (fase FI), só com migrations novas:
    - cada funcionário vira um item;
    - cada lançamento fica com o funcionário de maior percentual no rateio;
    - `rateios`, `partes_rateio` e `funcionarios` são removidas, e com elas o CPF cifrado (Spec 02 seção 6);
    - rascunho sem rateio vai para o item "A classificar", criado pela migration só se precisar.
11. **[Decisão da fase FI] Sem mês fechado, ou nada feito.** A migration de conversão para com erro se existir qualquer linha em `periodos_fechados`. Motivo: o snapshot de um mês fechado foi gravado no formato antigo (por funcionário), e o `invariantes:verificar` recalcula o snapshot e compara o hash (I7). Converter quebraria a prova para sempre, e reescrever os snapshots exigiria desligar o trigger da I7, o que a invariante proíbe. Os dados atuais são fictícios, então a saída é uma base nova (`migrate:fresh --seed`). A migration não tem `down()`: voltar só por backup.

## Alternativas

- **Manter funcionários e criar itens ao lado.** Descartada: o objetivo agora é ser genérico. Dois cadastros parecidos confundiriam o usuário e dobrariam relatórios e telas.
- **Cadastro de titulares (PF/PJ) com itens por titular.** Descartada na v1: o usuário escolheu "uma instalação = um controle". Volta como spec própria se surgir a necessidade (família ou escritório controlando vários titulares).
- **Manter o rateio entre itens.** Descartada: para finanças pessoais e de pequenas empresas, dividir uma nota entre itens é raro, e dois lançamentos resolvem. Sem rateio somem um editor, uma view SQL, uma invariante e o arredondamento por partes.
- **Item com direção (só custo ou só retorno).** Descartada: o exemplo do usuário ("gastos e/ou retornos") pede os dois no mesmo item; o ROI do item depende disso.
- **Outro nome no lugar de "Item"** ("Conta", "Centro", "Projeto"). Descartada: "item" é o termo que o usuário usa. "Conta" confunde com conta bancária, e "centro de custo" é jargão de empresa. O choque com "item da nota" é resolvido pela regra de nome do item 9.

## Consequências

- **Specs:** 00, 01, 02, 04, 10, 11, 12, 13 e 14 foram revistas e aprovadas em 2026-12-13. A fase **FI** (antes da F6) trocou o código: as Specs 02 e 04 estão `Implementada`.
- **Instalação com mês fechado não converte** (item 11). Hoje só existem bases de desenvolvimento e de teste; numa base real seria preciso um plano próprio (novo ADR).
- **Mais simples:** sai o `RateioEditor`, a view `partes_rateio`, a regra de sobra de centavos e o CPF cifrado com HMAC, junto com a chave `CPF_HASH_KEY` (removida do `.env.example`, do `make setup` e do CI na FI).
- **Privacidade melhor:** o sistema deixa de guardar dados pessoais de terceiros. O masker continua necessário por causa dos comprovantes.
- **Perda aceita:** um lançamento antes dividido entre funcionários fica inteiro num item. Os dados atuais são fictícios (seed), então nada real se perde.
- **ROI de itens só de gasto** (ex.: cartão de crédito) é −100% enquanto nada voltar. Isso é informação correta, não erro (Spec 10).
- O nome "Sistema de Investimento e Retorno por Funcionário" sai do PROMPT. O produto passa a ser um **controle financeiro por item, para pessoa física ou jurídica**.
