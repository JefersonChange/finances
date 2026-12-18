# Índice de especificações

> **O que é:** a lista de todas as specs do sistema, com status, fase e dependências.
> **Por que existe:** nenhuma linha de código é escrita antes de a spec correspondente estar `Aprovada` (PROMPT.md, seção 0.1).
> **Como ler:** comece pela [Spec 00](00-visao-geral.md). Cada spec segue o [_TEMPLATE.md](_TEMPLATE.md).

## Status possíveis
`Rascunho` → `Em revisão` → `Aprovada` (só o usuário aprova) → `Implementada` (ao fim da fase).

## Specs

| # | Spec | Status | Fase | Depende de |
|---|---|---|---|---|
| 00 | [Visão geral](00-visao-geral.md) | Aprovada | F0 | — |
| 01 | [Autenticação, papéis e auditoria](01-autenticacao-e-papeis.md) | Aprovada | F0, F1 | 00 |
| 02 | [Itens](02-itens.md) (antes: Funcionários) | Implementada | FI | 01 |
| 03 | [Tipos de lançamento](03-tipos-de-lancamento.md) | Implementada | F1, F2 | 01 |
| 04 | [Lançamentos](04-lancamentos.md) (antes: e rateio) | Implementada | F1, F2, FI | 01, 02, 03 |
| 05 | [Documentos: upload, normalização e estados](05-documentos-upload-e-normalizacao.md) | Implementada | F3 | 01, 04 |
| 06 | [Extração determinística](06-extracao-deterministica.md) | Implementada | F3 | 05 |
| 07 | [Extração com modelo local](07-extracao-modelo-local.md) | Implementada | F4 | 05, 06 |
| 08 | [Revisão lado a lado](08-revisao-lado-a-lado.md) | Implementada | F3 | 04, 05, 06 |
| 09 | [Recorrências](09-recorrencias.md) | Removida | — | — |
| 10 | [Relatórios e fechamento](10-relatorios-e-fechamento.md) | Aprovada | F5, FI | 02, 03, 04 |
| 11 | [Privacidade: masker](11-privacidade-masker.md) | Implementada | F6 | 06 |
| 12 | [Servidor MCP](12-servidor-mcp.md) | Implementada | F6 | 01, 02, 03, 04, 10, 11 |
| 13 | [Arquitetura do frontend](13-frontend-arquitetura.md) | Aprovada | F0, F2, F7 | 01 |
| 14 | [Infraestrutura e qualidade](14-infraestrutura-e-qualidade.md) | Aprovada | F0 | 00 |
| 15 | [Preparação para o RAG](15-preparacao-rag.md) | Removida | — | — |
| 16 | [Grupos](16-grupos.md) | Implementada | — | 02 |

## Fases e specs (PROMPT.md, seção 14)

| Fase | Specs que precisam estar `Aprovada` |
|---|---|
| F0 Fundação | 00, 01, 13 (parte F0), 14 |
| F1 Domínio | 02, 03, 04 |
| F2 Front base | 13 (+ telas de 02, 03, 04) |
| F3 Documentos | 05, 06, 08 |
| F4 Modelo local | 07 |
| F5 Relatórios | 10 |
| **FI Itens** | 00, 01, 02, 04, 10, 11, 12, 13, 14 (funcionários → itens, sem rateio; ADR 12) |
| F6 MCP | 11, 12 |
| F7 Acabamento | revisão de todas (+ observação: roteiro para MCP hospedado, Spec 12 seção 13) |

## ADRs previstos (`docs/adr/`)

| ADR | Arquivo | Escrito na fase |
|---|---|---|
| 1 | `0001-proposta-vs-fato.md` | F0 |
| 2 | `0002-modelo-local-cpu.md` | F4 |
| 3 | `0003-masker-php-vs-presidio.md` | F6 (escrito) |
| 4 | `0004-extracao-em-cascata.md` | F3 |
| 5 | `0005-numeros-via-sql.md` | F0 |
| 6 | `0006-sem-rag.md` | 2026-12-16 (RAG fora do projeto) |
| 7 | `0007-fechamento-e-ajustes.md` | F5 |
| 8 | `0008-spa-sanctum-cookie.md` | F0 |
| 9 | `0009-sem-markitdown.md` | F6 (escrito) |
| 10 | `0010-componentes-base-proprios.md` | F2 (pedido na seção 8.1 do PROMPT) |
| 11 | `0011-documento-anexo-do-lancamento.md` | 2026-12-13 |
| 12 | `0012-controle-financeiro-por-item.md` | 2026-12-13 (docs); código na fase FI (entregue) |
| 13 | `0013-grupo-opcional-do-item.md` | 2026-12-17 |
| 14 | `0014-graficos-apache-echarts.md` | 2026-12-17 |

---

## Mudanças em relação ao PROMPT.md (aprovadas pelo usuário em 2026-12-12)

Cada uma é registrada no ADR indicado quando ele for escrito.

1. **Sem leitura de QR Code** (Spec 06, Q06.1): os dados vêm só do próprio documento, sem acessar nada externo. O `NfceQrCodeExtractor` sai da v1; a cascata fica XML → texto do PDF → modelo local, e **a primeira com sucesso vence** (ADR 4).
2. **Ajuste pode ser negativo** (Spec 04, Q04.4): `CHECK (valor > 0 OR (origem = 'AJUSTE' AND valor <> 0))`. O ajuste guarda a diferença (ADR 7).
3. **Desaprovar em mês aberto** (Spec 04 RN-17): o admin pode voltar um aprovado para rascunho enquanto o mês está aberto; o AJUSTE fica para mês fechado (ADR 7).
4. ~~**Pseudônimos no MCP**~~ (sem efeito desde a mudança 10) (Specs 11 e 12): funcionário aparecia como primeiro nome + id + cargo (`Ana (#12)`), e não pelo nome completo (ADR 3).
5. **Unicidade de tipo por nome normalizado** (Spec 03 RN-02): `UNIQUE(nome_normalizado, direcao)`.
6. ~~OAuth no MCP~~ → **MCP só local** (Spec 12, Q12.4, 2026-12-13): token fixo com o hash no `.env`, cliente local na mesma máquina, sem `laravel/passport` e sem exposição pública. O PROMPT pedia tokens por usuário numa tela de Configurações; isso foi trocado por um token só, gerado por comando.
7. **MCP hospedado como observação da F7** (Spec 12 seção 13): o roteiro para subir o MCP num servidor (HTTPS, OAuth, Claude.ai) entra na fase final.
8. **Visualizador sem pdf.js** (Spec 08 seção 8, Spec 13 RN-01, 2026-12-13, F3): o backend já gera uma imagem por página; o front desenha essas imagens num `canvas` para foto e PDF. Sem `pdfjs-dist` (ADR 4).
9. **Tipo primeiro; extração preenche o formulário** (Specs 00, 03, 04, 05, 07, 08, [ADR 11](../adr/0011-documento-anexo-do-lancamento.md)): no cadastro o humano escolhe o tipo de custo ou de retorno. O comprovante é opcional; se vier, a extração preenche os campos e o arquivo fica ao lado. Sem comprovante, a tela Avisos só informa (Spec 04 RN-20). O modelo não classifica tipo. `AprovarDocumento` não cria lançamento. Recorrências saíram do produto (Spec 09).
10. **Controle financeiro por item** ([ADR 12](../adr/0012-controle-financeiro-por-item.md), 2026-12-13): o sistema deixa de ser "investimento e retorno por funcionário" e passa a controlar **qualquer item** (cartão de crédito, curso, carro, contrato), para pessoa física ou jurídica. Funcionário → Item; rateio sai (um item por lançamento); I3 redefinida e I4 retirada; pseudônimos do MCP saem. Nova fase **FI** antes da F6.
11. **Sem RAG** ([ADR 6](../adr/0006-sem-rag.md), 2026-12-16): o projeto não terá RAG nem preparação para ele. A Spec 15 fica `Removida`, o banco troca `pgvector/pgvector` por `postgres:19-bookworm` e a F7 perde o item "ADR 6 (RAG)". `texto_extraido`, `observacao`, `snapshot` e `mcp_lacunas` continuam, cada um pelo seu motivo.
12. **Grupo opcional no item** ([ADR 13](../adr/0013-grupo-opcional-do-item.md), Spec 16, 2026-12-17): o item pode pertencer a um grupo (Educação, Moradia, Alimentação, Assinaturas no seed). A cor do grupo é hexadecimal, escolhida num painel. O tipo do lançamento continua classificando o movimento. Revoga a Q02.5.
13. **Gráficos com Apache ECharts** ([ADR 14](../adr/0014-graficos-apache-echarts.md), Specs 10 e 13, 2026-12-17): o gráfico de evolução usa `echarts` (Apache License 2.0), carregado sob demanda com `Suspense`. Sai `vue-chartjs` + Chart.js. Os pontos continuam em centavos inteiros (I5); o texto do eixo e da dica usa `Intl`.

## Perguntas em aberto

Nenhuma.

## Decisões tomadas (resumo)

| Pergunta | Decisão |
|---|---|
| Q00.1 | Uma instalação = um controle financeiro (pessoa física ou empresa) |
| Q00.2 | `git init` + repositório privado no GitHub via `gh` (confirmado antes de rodar) |
| Q01.1 | Só admin gerencia itens e tipos |
| Q01.2 | ~~Só admin vê CPF completo~~ (sem efeito: itens não têm CPF) |
| Q01.3 | `consulta` vê todos os valores |
| Q01.4 | Sem "esqueci a senha"; admin redefine |
| Q01.5 | Quem cria pode aprovar (auditado) |
| Q02.1–Q02.3 | (Funcionários, histórico) centro de custo; `desligado_em`; `unaccent` |
| Q02.4–Q02.6 | Sem titular; grupo opcional (ADR 13, Q02.5 revogada); item sem direção (custos e retornos) |
| Q04.1 | (Histórico) rascunho podia ficar sem rateio |
| Q04.2 | Sobra de centavos vai para a maior parte |
| Q04.3 | Admin desaprova em mês aberto; AJUSTE só em mês fechado |
| Q04.4 | Negativo só em AJUSTE |
| Q04.5 | Sem trigger para Σ = 100 (histórico) |
| Q04.6 | Um item por lançamento; rateio sai |
| Q05.1 | 20 MB, 20 arquivos, 30 páginas |
| Q05.2 | Retenção indefinida na v1 |
| Q05.3 | Reenvio bloqueado; admin reabre rejeitado |
| Q05.4 | `consulta` não abre arquivos |
| Q06.1 | Sem QR Code; primeira estratégia com sucesso vence |
| Q06.2 | Sem XML de NFS-e na v1 |
| Q07.1 | Um modelo só; se o GLM-OCR não estruturar, troca-se o modelo (com benchmark) |
| Q07.2 | Sintéticos no repo + pasta real opcional fora do git |
| Q07.3 / Q07.4 | Até 5 páginas; Ollama com 8 CPUs / 6 GB |
| Q08.1 / Q08.2 | Pode lançar menos que a nota (itens ignorados com motivo); competência padrão = data de emissão |
| Q09.1 / Q09.2 | Primeira geração se `inicio ≤ data de geração`; 06:00 |
| Q10.1–Q10.4 | Não fecha com pendências; nunca reabre; ordem livre; trigger para I7 |
| Q11.1 / Q11.2 | `[CPF]`/`[CNPJ]`; ~~pseudônimos no MCP~~ (sem efeito desde o ADR 12) |
| Q12.1–Q12.3 | HTTP + stdio dev (Q12.2). Q12.1 e Q12.3 substituídas pela Q12.4 |
| Q12.4 | MCP só local: token fixo com hash no `.env`, em nome de `MCP_USUARIO_EMAIL`; MCP hospedado vira observação da F7 |
| Q13.1 / Q13.2 | Zod à mão + teste de comparação; sem tema escuro |
| Q14.1–Q14.4 | Só local; cobertura ≥ 90%; `intervention/image`; sessões no Redis |
| Q15.1 | ~~Gatilho do RAG: ≥ 10 lacunas qualitativas em 30 dias~~ (sem efeito: Spec 15 removida, ADR 6) |
| Q16.1 | Comprovante primeiro no cadastro; extração preenche o formulário; tipo só o humano (ADR 11) |
| Q04.7 | Comprovante opcional em custo e retorno; tela Avisos só informa (Spec 04 RN-20, ADR 11 item 7) |

## Histórico
| Data | Mudança | Motivo |
|---|---|---|
| 2026-12-17 | Q04.7: comprovante opcional; tela Avisos só informa (ADR 11 item 7) | Pedido do usuário |
| 2026-12-13 | Specs da mudança 10 → Aprovada; fase FI liberada | Aprovação explícita do usuário |
| 2026-12-16 | Mudança 11: Spec 15 → Removida; ADR 6 escrito; banco em `postgres:19-bookworm` | Decisão do usuário: sem RAG (ADR 6) |
| 2026-12-13 | Mudança 10 / ADR 12: controle financeiro por item (PF ou PJ); fase FI; specs 00, 01, 02, 04, 10–14 → Em revisão; specs 02 e 04 renomeadas | Pedido do usuário (mudança de escopo) |
| 2026-12-13 | Gastos e retornos por funcionário; dropdown de tipo separado por direção | Pedido do usuário |
| 2026-12-13 | ADR 11: comprovante primeiro; extração preenche o formulário; `lancamento_id` null até o save | Pedido do usuário |
| 2026-12-13 | ADR 11 implementado: anexo no lançamento; conferir documento não cria nem aprova lançamento | Pedido do usuário |
| 2026-12-13 | Mudança 9 / Q16.1: documento anexo do lançamento; tipo só o humano escolhe; ADR 11 | Pedido do usuário (docs; sem código) |
| 2026-12-13 | F4 entregue: spec 07 → Implementada; ADR 2 escrito; `glm-ocr` confirmado com benchmark | Fim da F4 |
| 2026-12-13 | F3 entregue: specs 05, 06 e 08 → Implementada; ADR 4 escrito; mudança 8 (visualizador sem pdf.js) | Fim da F3 |
| 2026-12-13 | F2 entregue: specs 02, 03 e 04 → Implementada; ADR 10 escrito | Fim da F2 |
| 2026-12-13 | Q12.4 decidida (MCP só local, token no `.env`); nenhuma pergunta em aberto; Spec 12 → Aprovada (todas as specs aprovadas) | Resposta e aprovação do usuário |
| 2026-12-13 | F1 entregue: API de domínio das specs 01, 02, 03 e 04 (telas na F2); `periodos_fechados` e `Roi` antecipados da Spec 10 | Fim da F1 |
| 2026-12-13 | F0 entregue: specs 00, 01, 13 e 14 parcialmente implementadas (continuam `Aprovada` até as fases que as completam) | Fim da F0 |
| 2026-12-12 | Criação do índice e das specs 00–15 | Fase S |
| 2026-12-12 | Specs 00–11 e 13–15 aprovadas; 12 aguarda Q12.4 | Aprovação explícita do usuário |
| 2026-12-12 | Perguntas respondidas; mudanças em relação ao PROMPT listadas; só Q12.4 aberta (para a F6) | Respostas do usuário |
