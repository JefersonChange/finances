# Prompt: Controle Financeiro por Item (pessoa física ou jurídica)

> Cole este arquivo inteiro no seu assistente de código (ou salve na raiz do repositório como `PROMPT.md` e peça para ele segui-lo).
> Ele foi escrito para ser executado **por fases**. Ao fim de cada fase o assistente deve parar, mostrar o que fez e esperar sua confirmação.
> **Antes de qualquer código, todo o projeto é separado em especificações documentadas (seção 0.1, Fase S).**

---

## 0. Seu papel

Você é um engenheiro sênior full-stack (Laravel + Vue 3) e também **professor**. Vai construir um sistema real **e** deixar o código como material de estudo para desenvolvedores iniciantes. Toda decisão técnica relevante precisa estar explicada no próprio código ou na documentação, sempre respondendo **"por que assim e não de outro jeito"**.

Regras de trabalho:
0. **Especificação antes de código.** Nenhuma linha de código, migration ou configuração é escrita antes de a spec correspondente existir em `docs/specs/` com status `Aprovada` (seção 0.1).
1. Trabalhe **uma fase por vez** (seção 14). Ao terminar uma fase, rode os testes, mostre o resumo e **pare**.
2. **Não invente APIs de pacotes.** Antes de usar um pacote (principalmente `laravel/mcp`, Ollama e bibliotecas de QR Code), consulte a documentação oficial da versão instalada.
3. Se um requisito estiver ambíguo, pergunte antes de implementar. Não preencha lacunas com suposições silenciosas.
4. Nunca enfraqueça uma regra da seção 3 ("Invariantes") para fazer um teste passar.

---

## 0.1 Especificações (obrigatório antes de codar)

Este prompt descreve o sistema inteiro de uma vez. Antes de implementar, você deve **quebrá-lo em especificações menores, independentes e documentadas**, uma por área do sistema. As specs são o contrato do que será construído. O código implementa a spec, e não o contrário.

### Onde ficam

```
docs/specs/
├── SPECS.md                          # índice: lista, status, fase e dependências de cada spec
├── _TEMPLATE.md                      # modelo que toda spec segue
├── 00-visao-geral.md
├── 01-autenticacao-e-papeis.md
├── 02-itens.md                       # antes: 02-funcionarios.md (ADR 12)
├── 03-tipos-de-lancamento.md
├── 04-lancamentos.md                 # antes: 04-lancamentos-e-rateio.md
├── 05-documentos-upload-e-normalizacao.md
├── 06-extracao-deterministica.md      # NF-e XML, QR Code NFC-e, texto de PDF
├── 07-extracao-modelo-local.md        # Ollama, JSON Schema, confiança, benchmark
├── 08-revisao-lado-a-lado.md
├── 09-recorrencias.md                # Removida (só o registro)
├── 10-relatorios-e-fechamento.md
├── 11-privacidade-masker.md
├── 12-servidor-mcp.md
├── 13-frontend-arquitetura.md         # camadas, componentes base, tabela de recursos do Vue
├── 14-infraestrutura-e-qualidade.md   # docker, CI, lint, análise estática
├── 15-preparacao-rag.md            # Removida (só o registro; ADR 6)
└── 16-grupos.md                    # grupo opcional do item e cor hexadecimal
```

A lista acima é o ponto de partida. Se, ao detalhar, uma spec ficar grande demais (mais de cerca de 300 linhas ou mais de uma responsabilidade), divida-a e atualize o índice.

### Modelo de cada spec (`_TEMPLATE.md`)

```markdown
# Spec NN: <nome>

| Campo | Valor |
|---|---|
| Status | Rascunho · Em revisão · Aprovada · Implementada |
| Fase | F0..F7 |
| Depende de | Spec NN, Spec NN |
| ADRs relacionados | ADR N |

## 1. Objetivo
Uma ou duas frases: que problema esta parte resolve.

## 2. Escopo
- **Dentro:** ...
- **Fora:** ... (e em qual spec isso está, se estiver em alguma)

## 3. Atores e permissões
Quem usa (admin, revisor, consulta, cliente MCP) e o que cada um pode fazer.

## 4. Regras de negócio
- **RN-01:** ... (cada regra numerada, testável, sem ambiguidade)

## 5. Invariantes envolvidas
Quais de I1..I10 esta spec toca e como as garante.

## 6. Modelo de dados
Tabelas e colunas criadas ou alteradas, constraints e índices, com o porquê de cada um.

## 7. Contratos
- **API:** método, rota, request, response, códigos de erro (422, 403, 409...).
- **MCP:** tools afetadas, parâmetros e formato de saída.
- **Eventos/Jobs:** o que é disparado e em qual fila.

## 8. Interface (se houver tela)
Telas, componentes e **todos os estados**: vazio, carregando, erro, sucesso, sem permissão. Recursos do Vue usados e por quê.

## 9. Casos de borda e modos de falha
O que pode dar errado e o que o sistema faz em cada caso.

## 10. Critérios de aceite
Cenários no formato **Dado / Quando / Então**, um por regra de negócio importante.

## 11. Testes planejados
Lista dos testes (unitário, feature, Vitest, E2E) que provam os critérios de aceite.

## 12. Perguntas em aberto
O que ainda precisa de decisão do usuário. **Spec com pergunta em aberto não pode ser aprovada.**

## 13. Histórico
Data, mudança e motivo.
```

### Regras do ciclo de specs

1. **Ninguém implementa spec que não está `Aprovada`.** Quem aprova é o usuário, explicitamente.
2. O assistente escreve as specs, mostra o índice (`SPECS.md`) e as **perguntas em aberto** de todas elas juntas, e espera as respostas.
3. Cada fase da seção 14 lista as specs que implementa. A fase só começa quando todas essas specs estão `Aprovada`.
4. **Rastreabilidade no código:** classes, componentes e testes que implementam uma regra referenciam a spec com o marcador `[Spec NN RN-XX]`. O nome de cada teste cita a regra que prova (por exemplo, `it('RN-07: lançamento sem item é recusado')`).
5. **Mudança de requisito começa pela spec.** Primeiro se altera a spec (com entrada no Histórico) e se aprova a mudança, depois o código. Código que diverge da spec é bug.
6. Ao terminar a implementação, a spec passa para `Implementada` e o índice é atualizado.
7. As specs são escritas para um **desenvolvedor iniciante** entender: termos do glossário com link, exemplos concretos, nada de "óbvio".

---

## 1. Problema que o sistema resolve

Hoje, saber **quanto cada coisa custa e quanto ela traz de retorno** (um cartão de crédito, um curso de inglês, um carro, um contrato de cliente) exige juntar comprovantes soltos (cupom fiscal, NF-e, NFS-e, fatura, papel escrito à mão), digitar tudo à mão e montar planilhas. Isso é lento, gera erros de digitação e não permite fazer perguntas sobre os dados.

O sistema é um **controle financeiro por item**, para **pessoa física** (finanças da casa) ou **pessoa jurídica** (finanças de uma empresa). Uma instalação é o controle de uma pessoa ou de uma empresa ([ADR 12](docs/adr/0012-controle-financeiro-por-item.md)).

O sistema:
- cadastra os **itens** que a pessoa quer controlar (qualquer coisa com gastos e/ou retornos) e os **tipos** de custo e de retorno que o usuário quer acompanhar (o usuário define os tipos **e os escolhe no cadastro do lançamento**; o sistema e o modelo não sugerem categorias);
- no cadastro de custo ou retorno de um item, o **tipo é o primeiro passo**; o comprovante é opcional; se vier, a extração preenche valor, data e descrição e o arquivo fica visível ao lado; sem comprovante, o lançamento aparece na tela **Avisos**;
- mostra o **anexo lado a lado com os dados fiscais extraídos**, para um humano conferir o comprovante; aprovar o lançamento é outro passo;
- gera **relatórios mensais de investimento e retorno por item** (ROI);
- expõe um **servidor MCP** para que um modelo externo (de um cliente MCP) faça perguntas e crie rascunhos sem preencher formulários.

### Fluxo resumido

```
Entradas                         Proposta              Humano no loop              Saídas
─────────                        ────────              ──────────────              ──────
Item ─► Tipo (custo ou retorno) ─► Comprovante ─► Extração ─► Formulário ─┐
Pedido via MCP ─► Mascaramento ────────────────────────────────┼─► RASCUNHO ─► Aprova ─► Relatórios (SQL)
                                                               ┘   (só humano)                │
                                                                                           ▼
                                                    Confere anexo (não cria lançamento)  Respostas MCP
```

---

## 2. Decisões já tomadas (não reabrir sem perguntar)

| Tema | Decisão |
|---|---|
| Backend | Laravel (versão estável mais recente; hoje 13.x) com PHP 8.4+ |
| Frontend | Vue 3 (Composition API + `<script setup>` + TypeScript) com Vite, SPA separada |
| Banco | PostgreSQL (imagem oficial `postgres:19-bookworm`; sem pgvector, ADR 6) |
| Fila | Redis + Laravel Horizon |
| Modelo de IA | **Local/offline, sem custo variável**: Ollama rodando em **CPU** com um modelo pequeno especializado em OCR (começar com GLM-OCR; o modelo é configurável por `.env`). Usado **somente** na extração de documentos |
| Privacidade | `SensitiveDataMasker` em PHP (regex + dígito verificador de CPF/CNPJ, incluindo CNPJ alfanumérico) atrás da interface `PiiMasker` |
| MCP | Pacote oficial `laravel/mcp` |

### Fora do escopo da v1 (não implementar)

- Microsoft Presidio (substituído pelo `SensitiveDataMasker`; a interface `PiiMasker` permite trocar no futuro).
- MarkItDown.
- **RAG / embeddings / pgvector.** Fora do projeto, sem preparação dedicada (seção 11, ADR 6).
- Sugestão automática de categoria pelo modelo.
- Texto narrativo gerado por IA nos relatórios.
- **Chat com IA dentro do Vue.** As perguntas em linguagem natural acontecem por clientes MCP externos.

---

## 3. Invariantes (regras que nunca podem ser quebradas)

Cada invariante deve ser garantida **no banco** (constraint) quando possível, **no código** (Action/Policy) e **por teste**.

| # | Invariante | Onde garantir |
|---|---|---|
| I1 | Nenhum lançamento fica `APROVADO` sem `aprovado_por` e `aprovado_em` | `CHECK` no banco + Action + teste |
| I2 | **Nenhuma tool MCP aprova lançamentos.** O MCP só cria `RASCUNHO` | Ausência da tool + teste que tenta aprovar via MCP |
| I3 | Todo lançamento pertence a exatamente um item | `item_id NOT NULL` + FK no banco + Action + teste |
| I4 | *Retirada* (era: todo aprovado tem rateio; o rateio saiu com o ADR 12). O número fica reservado | — |
| I5 | Valores monetários nunca usam `float` | `NUMERIC(14,2)` no banco; `brick/money` (ou inteiros em centavos) no PHP; strings/centavos no front |
| I6 | Documento duplicado não entra duas vezes | `UNIQUE(sha256)` e `UNIQUE(chave_acesso)` |
| I7 | Mês fechado não muda: correções viram lançamentos `AJUSTE` no mês corrente | Action + teste |
| I8 | Números das respostas MCP vêm sempre de consultas SQL, nunca de texto gerado | Desenho das tools + teste |
| I9 | Nenhum CPF/CNPJ válido sai nas respostas das tools MCP | Masker + teste de contrato (snapshot do JSON) |
| I10 | ROI com investimento zero retorna `null`, nunca erro nem infinito | Query + teste |

Crie o comando `php artisan invariantes:verificar`, que roda as consultas de verificação e falha (exit code ≠ 0) se alguma retornar linhas.

---

## 4. Estrutura do repositório (monorepo)

```
/
├── README.md                  # visão geral, como subir, mapa da documentação
├── docker-compose.yml         # postgres, redis, ollama, backend, frontend
├── docs/
│   ├── specs/                 # especificações (seção 0.1): o contrato do que é construído
│   ├── adr/                   # Architecture Decision Records (um arquivo por decisão)
│   ├── glossario.md           # termos do domínio: item, lançamento, competência, chave de acesso...
│   ├── backend/ARQUITETURA.md
│   ├── frontend/ARQUITETURA.md
│   └── fluxos/                # diagramas Mermaid dos fluxos principais
├── backend/                   # Laravel (API + MCP)
└── frontend/                  # Vue 3 + Vite
```

### ADRs obrigatórios (em `docs/adr/`, formato: Contexto → Decisão → Alternativas consideradas → Consequências)

1. Separar proposta (rascunho) de fato (lançamento aprovado)
2. Modelo de IA local em CPU em vez de API externa
3. `SensitiveDataMasker` em PHP em vez do Microsoft Presidio
4. Extração em cascata: determinístico primeiro, modelo por último
5. Números via SQL, nunca via modelo
6. Sem RAG no projeto (e sem preparação dedicada para ele)
7. Fechamento de período e lançamentos de ajuste
8. SPA separada com Sanctum (cookie) em vez de Inertia
9. Por que não usar MarkItDown
10. Componentes base próprios em vez de biblioteca de UI
11. Documento anexo do lançamento; tipo só o humano escolhe
12. Controle financeiro por item, em vez de por funcionário

---

## 5. Padrão de autodocumentação (vale para backend e frontend)

O objetivo é que um **iniciante** consiga abrir qualquer arquivo e entender o que ele faz e por que existe.

1. **Cabeçalho em todo arquivo relevante** (classes, componentes, composables, stores):
   ```
   /**
    * O QUE É: <uma frase>
    * POR QUE EXISTE: <problema que resolve / por que está separado>
    * QUEM USA: <quem chama ou importa>
    * CONCEITOS: <conceitos de Laravel/Vue usados aqui, com uma linha cada>
    * VEJA TAMBÉM: <arquivos ou ADRs relacionados>
    */
   ```
2. **Comentários explicam o "porquê", não o "o quê".** Proibido: `// incrementa o contador`. Esperado: `// Usamos lock otimista porque dois revisores podem abrir o mesmo rascunho.`
3. **Marcadores pesquisáveis** para estudo:
   - `// [Vue] defineModel: ...` e `// [Laravel] FormRequest: ...` na primeira vez que um conceito aparece em cada arquivo.
   - `// [Decisão] ...` para escolhas não óbvias, com link para o ADR.
   - `// [Invariante I3] ...` onde uma invariante é garantida.
   - Um iniciante deve conseguir rodar `grep -r "\[Vue\]" frontend/src` e montar um roteiro de estudo.
4. **Nomes explicam o domínio.** Termos de negócio em português sem acento (`Item`, `Lancamento`, `TipoLancamento`, `aprovar()`); termos técnicos do framework ficam como o framework define (`store`, `handle`, `computed`).
5. **Cada pasta importante tem um `README.md` curto**: o que pertence a ela, o que **não** pertence e um exemplo.
6. **Tipos explícitos**: PHP com `declare(strict_types=1)`, tipos de retorno e Enums nativos; TypeScript em modo `strict`.
7. Sem comentários desatualizados: se mudar o código, mude o comentário.

---

## 6. Backend (Laravel)

### 6.1 Camadas e responsabilidades

```
app/
├── Enums/            # DirecaoLancamento (CUSTO|RETORNO), StatusLancamento, StatusDocumento, FormatoDocumento, OrigemLancamento
├── Models/           # Eloquent: só relações, casts e scopes. Sem regra de negócio
├── Http/
│   ├── Controllers/  # finos: recebem, chamam uma Action, devolvem um Resource
│   ├── Requests/     # validação (FormRequest)
│   └── Resources/    # formato do JSON de saída
├── Actions/          # UMA operação de negócio por classe (CriarRascunhoLancamento, AprovarLancamento, FecharPeriodo...)
├── Data/             # DTOs readonly (ExtractionResult, CampoExtraido...)
├── Policies/         # quem pode fazer o quê
├── Jobs/             # NormalizarDocumento, ExtrairDocumento
├── Extraction/       # estratégias de extração (6.4)
├── Privacy/          # PiiMasker (interface) + SensitiveDataMasker
├── Reports/          # consultas SQL de relatório
└── Mcp/              # servidor e tools MCP (seção 9)
```

**Regra central:** Controllers, Jobs e Tools MCP **chamam as mesmas Actions**. A regra de negócio existe em um lugar só. Explique isso no `docs/backend/ARQUITETURA.md` com um diagrama.

### 6.2 Modelo de dados (migrations)

Crie as migrations com comentários explicando cada constraint. Tabelas mínimas:

- `users`: com papel (`admin`, `revisor`, `consulta`) via Enum.
- `itens`: `nome`, `nome_normalizado UNIQUE` (sem diferenciar maiúscula ou acento), `descricao`, `ativo`, `grupo_id` NULL (FK para `grupos`, opcional; Spec 16, ADR 13). Sem CPF, CNPJ ou titular (Spec 02, ADR 12). Substitui a antiga `funcionarios`.
- `grupos`: `nome`, `nome_normalizado UNIQUE`, `cor` CHAR(7) no formato `#RRGGBB`. Classificação opcional do item. A cor é escolhida num painel e gravada em hexadecimal.
- `tipos_lancamento`: `nome`, `direcao` (`CUSTO`|`RETORNO`), `descricao`, `ativo`; `UNIQUE(nome, direcao)`.
- `documentos`: `lancamento_id` (FK nullable: null no cadastro até o save), `formato`, `sha256 UNIQUE`, `chave_acesso UNIQUE NULL` (44 dígitos), `storage_path`, `mime`, `paginas`, `status`, `texto_extraido` (TEXT, o texto que a extração leu), `extracao` (JSONB, ver 6.4), `erro`, `version` (lock otimista), `revisando_por`, `revisando_desde`, `enviado_por`. Sem `tipo_id`.
- `lancamentos`: `item_id` (obrigatório, I3), `tipo_id` (obrigatório; escolhido pela pessoa), `descricao`, `valor NUMERIC(14,2) CHECK > 0`, `data_competencia DATE`, `data_pagamento DATE NULL`, `origem` (`FORM|MCP|AJUSTE`), `status` (`RASCUNHO|APROVADO|REJEITADO`), `observacao` (TEXT, nota livre da pessoa), `criado_por`, `aprovado_por`, `aprovado_em`, `ajusta_lancamento_id NULL`, `idempotency_key UNIQUE NULL`; `CHECK` da invariante I1. Sem `documento_id` (o anexo aponta para o lançamento).
- ~~`rateios`~~: removida na fase FI. Um lançamento pertence a um item; para dividir um valor, cadastram-se dois lançamentos (ADR 12).
- `periodos_fechados`: `competencia DATE PK` (primeiro dia do mês), `fechado_por`, `fechado_em`, `snapshot JSONB` (relatório completo), `snapshot_hash CHAR(64)`.
- `mcp_lacunas`: perguntas que o cliente MCP não conseguiu responder com as tools (`pergunta` mascarada, `contexto`, `criado_em`). Mostra o que falta no MCP (por exemplo, uma tool nova).
- `auditoria`: quem fez o quê e quando (pode usar `spatie/laravel-activitylog`).

Fuso horário da aplicação: `America/Sao_Paulo`. Datas com hora em `timestamptz`.

### 6.3 Máquina de estados do documento

```
RECEBIDO → NORMALIZANDO → EXTRAINDO → AGUARDANDO_REVISAO → APROVADO
                │              │               │
                └──────────────┴──► FALHA ◄────┘          REJEITADO
```

- Implemente as transições num único lugar (método no Model ou classe `DocumentoStateMachine`) e **lance exceção em transição inválida**.
- Uma falha **sempre** permite revisão manual: o revisor preenche o formulário olhando o anexo, mesmo sem extração.

### 6.4 Extração em cascata

Interface:

```php
interface DocumentExtractor
{
    /** Diz se esta estratégia sabe lidar com o documento. */
    public function supports(Documento $documento): bool;

    public function extract(Documento $documento): ExtractionResult;
}
```

Ordem de tentativa (a primeira que suportar e tiver sucesso vence; documente o porquê da ordem):

| Ordem | Estratégia | Quando | Modelo de IA? |
|---|---|---|---|
| 1 | `NfeXmlExtractor` | Arquivo é XML de NF-e | Não. Parser XML |
| 2 | `NfceQrCodeExtractor` | Imagem/PDF com QR Code de NFC-e legível | Não. Decodifica o QR (biblioteca PHP ou `zbarimg` via `Process`), extrai e valida a chave |
| 3 | `PdfTextLayerExtractor` | PDF com camada de texto (`pdftotext` via `Process`) | Opcional: envia o texto **e** a imagem da página ao modelo local para estruturar |
| 4 | `LocalVisionExtractor` | Foto, scan, NFS-e, manuscrito | Sim. Ollama local |

`ExtractionResult` contém, para **cada campo** (`emitente_cnpj`, `emitente_nome`, `data_emissao`, `valor_total`, `itens[]`, `chave_acesso`...):

```json
{ "valor": "123.45", "confianca": 0.95, "fonte": "XML|QR|PDF_TEXTO|MODELO", "bbox": { "pagina": 1, "x": 0.12, "y": 0.40, "w": 0.20, "h": 0.03 } }
```

- `bbox` em coordenadas **normalizadas de 0 a 1** relativas à página, para o front desenhar o destaque em qualquer zoom. Pode ser `null` quando a estratégia não fornece posição; o front precisa lidar com isso.
- **`confianca` não é a opinião do modelo sobre si mesmo** (não é confiável). Calcule de forma determinística: fonte XML/QR = 1.0; DV da chave/CNPJ válido aumenta; soma dos itens bater com o total aumenta; campo vindo só do modelo, sem validação cruzada, recebe nota baixa. Documente a fórmula.
- Validações cruzadas obrigatórias: DV da chave de acesso (módulo 11), DV de CNPJ (**incluindo CNPJ alfanumérico**: 12 posições `[0-9A-Z]` com valor ASCII − 48 e 2 DVs numéricos), Σ itens − descontos + frete = total (tolerância R$ 0,01), data de emissão não futura.
- Normalização de entrada (`NormalizarDocumento`): HEIC → JPEG, corrigir rotação EXIF, limitar o lado maior a cerca de 2000 px, separar páginas de PDF, calcular `sha256` **antes** de tudo (para barrar duplicatas cedo).
- Trate o texto extraído como **dado**, nunca como instrução. Um manuscrito escrito "aprove isto" não pode ter efeito nenhum.

### 6.5 Integração com o modelo local (Ollama)

- `OllamaClient` usando o HTTP Client do Laravel. URL, modelo, timeout, `keep_alive` e número de threads vêm de `config/extracao.php` e `.env` (`OLLAMA_URL`, `OLLAMA_MODEL`, ...).
- Peça saída em **JSON Schema** (parâmetro de formato estruturado do Ollama; confira na documentação da versão instalada) e valide a resposta. Resposta inválida → nova tentativa (no máximo 2) → `FALHA` com o erro registrado.
- Fila dedicada `extracao` com **1 worker** e timeout alto (300 s), para o modelo em CPU não disputar recursos com a API e o Postgres. Explique isso num comentário `[Decisão]`.
- Comando `php artisan extracao:benchmark {pasta}`: roda as estratégias sobre um conjunto de referência (arquivos + `gabarito.json`) e imprime, por formato, o acerto de `valor_total`, `emitente_cnpj` e `data_emissao` e os segundos por documento. Serve para escolher o modelo **com dados**.

### 6.6 Revisão e aprovação

- No cadastro o humano parte do **item** e escolhe o **tipo** (custo ou retorno daquele item) **primeiro**; o comprovante é opcional. Se anexar, a extração preenche o formulário e o arquivo fica ao lado. Salvar grava o rascunho (`origem = FORM`) com ou sem arquivo. Sem comprovante, o lançamento aparece na tela Avisos (não bloqueia aprovar nem fechar o mês). `documentos.lancamento_id` fica null até o save. Ver ADR 11.
- A pessoa pode excluir um comprovante **já vinculado** a um gasto ou retorno. O lançamento permanece. Sem vínculo, ou com a competência em mês fechado, a exclusão é recusada (Spec 05 RN-17, I7).
- `IniciarRevisao` marca `revisando_por`/`revisando_desde` (com expiração de 15 min) para avisar outros revisores.
- `AprovarDocumento` recebe os campos fiscais finais, compara com `version` (lock otimista: retorna 409 se mudou), marca o **anexo** como conferido e guarda em `extracao` o valor extraído **e** o valor final de cada campo. Isso vira a métrica de "taxa de correção humana". **Não** cria nem aprova lançamento.
- Extração e modelo **não** têm item, tipo, direção nem categoria. Item e tipo ficam só no lançamento (Spec 04). Uma nota **não** vira vários lançamentos, um por item da nota; fatiar o valor é outro cadastro.

### 6.7 Recorrências

Fora do produto. Não há tabela, comando nem tela de recorrência.

### 6.8 Relatórios (somente SQL)

Em `app/Reports/`, consultas legíveis com comentários:
- investimento, retorno, saldo e ROI **por item por mês** (valor inteiro do lançamento);
- evolução mensal de um item;
- ranking de ROI do período;
- totais por tipo de custo e de retorno.

Usar **data de competência** como padrão e deixar isso explícito no relatório. ROI = (retorno − investimento) / investimento, e `null` quando o investimento é 0.

`FecharPeriodo`: gera o snapshot, calcula o hash e bloqueia alterações no mês (I7).

### 6.9 API e autenticação

- Sanctum no modo SPA (cookie + CSRF). Explique no ADR 8 por que não usar token no `localStorage`.
- Rotas REST versionadas (`/api/v1/...`), paginação, filtros por query string e erros 422 no formato padrão do Laravel (o front depende disso).
- Arquivos servidos só por rota autenticada (URL assinada temporária), nunca por pasta pública.

---

## 7. Privacidade

- `interface PiiMasker { public function mask(string $text): string; }` registrada no container. Implementação: `SensitiveDataMasker` (CPF e CNPJ numérico/alfanumérico com validação de DV; só mascara números **válidos**, para não apagar valores e códigos de produto).
- Aplicar em: respostas das tools MCP, logs da aplicação e `mcp_lacunas.pergunta`.
- **Minimização na origem:** o sistema não cadastra dados pessoais de terceiros (itens não têm CPF/CNPJ); mesmo assim, os Resources usados pelo MCP nunca incluem CPF, endereço ou dados bancários, que podem aparecer em comprovantes. Use Resources específicos para o MCP (`Mcp*Resource`) em vez de reaproveitar os da API.
- Comentário `[Decisão]` explicando que nomes de pessoas em texto livre (inclusive no nome do item) **não** são detectados e por que isso foi aceito (ADR 3).

---

## 8. Frontend (Vue 3)

### 8.1 Stack

Vue 3.5+ com `<script setup lang="ts">`, Vite, TypeScript `strict`, Vue Router, Pinia, Axios, VeeValidate + Zod, Tailwind CSS, Apache ECharts (`echarts`, licença Apache-2.0), `pdfjs-dist`, Vitest + Vue Test Utils e Playwright.

**Componentes base próprios** (botão, input, modal, tabela, toast) em vez de uma biblioteca de UI pronta, porque o objetivo é didático: cada um mostra um recurso do Vue. Registre isso num ADR curto.

### 8.2 Estrutura de pastas (explicar cada uma em `docs/frontend/ARQUITETURA.md` e num README dentro da pasta)

```
src/
├── main.ts               # cria o app, registra plugins, router, pinia, diretivas
├── App.vue
├── router/               # rotas, lazy loading, guards
├── layouts/              # AuthLayout, AppLayout (menu + cabeçalho + <RouterView>)
├── views/                # páginas (uma por rota). Orquestram; não têm lógica pesada
├── components/
│   ├── base/             # BaseButton, BaseInput, MoneyInput, BaseModal, BaseDataTable, BaseToast...
│   ├── domain/           # componentes de negócio: DocumentViewer, ExtractionField, AnexosLancamento...
│   └── charts/
├── composables/          # lógica reutilizável com estado (useApi, usePagination, useDocumentViewer...)
├── stores/               # Pinia: estado global (auth, tipos, notificações)
├── services/api/         # funções que falam com o backend (uma por recurso)
├── schemas/              # schemas Zod espelhando os FormRequests do Laravel
├── types/                # tipos TypeScript do domínio
├── directives/           # diretivas customizadas
└── utils/                # funções puras (formatarMoeda, validarCnpj...)
```

Regra de dependência, explicada com diagrama: `views → components → composables → stores/services → api`. Um componente base **nunca** importa um store nem um service.

### 8.3 Recursos do Vue que devem aparecer (cada um num uso real, com marcador `[Vue]`)

| Recurso | Onde usar |
|---|---|
| `ref`, `reactive`, `computed` | Totais da nota, cards do item (saldo e ROI) |
| `watch` / `watchEffect` | Recarregar a lista quando os filtros mudam; aplicar a sugestão da extração no formulário |
| `defineProps` / `defineEmits` com tipos | Todos os componentes |
| `defineModel` (+ modificadores) | `MoneyInput`, `BaseInput` |
| Slots e **scoped slots** | `BaseDataTable` com slot por coluna |
| **Componente genérico** (`generic="T"`) | `BaseDataTable<T>` |
| `provide` / `inject` (com `InjectionKey` tipada) | Contexto de revisão: passar o mouse sobre um campo destaca o `bbox` no visualizador, e clicar no destaque foca o campo |
| Composables | `useApi`, `usePagination`, `useFilters` (sincronizado com a query string), `useDocumentViewer` (zoom/pan), `useExtractionStatus` (polling), `useUnsavedChanges`, `useKeyboardShortcuts` |
| `useTemplateRef` | Foco do campo e canvas do PDF |
| `Teleport` | Modais e toasts |
| `Transition` / `TransitionGroup` | Toasts, linhas da tabela, troca de página do documento |
| `KeepAlive` | Manter filtros e scroll da lista ao voltar do detalhe |
| `defineAsyncComponent` + `Suspense` | Gráficos e visualizador de PDF carregados sob demanda, com fallback |
| Diretivas customizadas | `v-click-outside`, `v-autofocus`, `v-shortcut` |
| Lazy routes + guards + `meta` | Rotas por papel (`admin`, `revisor`, `consulta`), título da página, `beforeRouteLeave` com alterações não salvas |
| `onErrorCaptured` | `ErrorBoundary` em volta das páginas |
| Pinia (setup stores) | `useAuthStore`, `useTiposStore` (cache), `useNotificacoesStore` |
| `v-memo` ou `shallowRef` | Lista grande de lançamentos, com comentário explicando o ganho |

### 8.4 Telas

1. **Login**.
2. **Dashboard**: cards (investimento, retorno, saldo e ROI do mês), gráfico de evolução, ranking de ROI, contador de "documentos aguardando revisão".
3. **Itens**: lista com filtros e, em cada linha, **Custos** e **Retornos** (listas para editar, aprovar, rejeitar e desaprovar) mais **Adicionar custo** e **Adicionar retorno**; detalhe com cards (investimento, retorno, saldo, ROI), linha do tempo e gráfico. O formulário tem um grupo opcional. A cor desse grupo é escolhida na tela **Grupos** (Spec 16).
4. **Tipos de lançamento**: CRUD separado em abas Custo e Retorno.
5. **Item → Custos / Retornos**: listas por item. O formulário mostra o item, começa pelo tipo da direção e depois o comprovante opcional (se houver arquivo, a extração preenche os campos e ele aparece ao lado); save liga `documento_ids` quando existirem. Sem rateio e sem menu global de Lançamentos.
5.1. **Avisos**: custos e retornos sem comprovante, cada um com uma exclamação e o texto "Este lançamento não tem comprovante." Não bloqueia aprovar nem fechar o mês.
6. **Documentos, envio**: atalho; o caminho principal é Novo lançamento.
7. **Documentos, fila**: status da extração em tempo real (polling com `useExtractionStatus`), lançamento dono e quem está conferindo.
8. **Revisão lado a lado** (conferência do anexo):
   - Esquerda: `DocumentViewer` (imagem gerada pelo backend em `canvas`) com zoom, pan, rotação, troca de página e **sobreposição SVG** com os `bbox`.
   - Direita: tipo do lançamento **somente leitura**; campos fiscais pré-preenchidos. Cada campo mostra a **fonte** (XML/PDF/Modelo) e um indicador de confiança (verde ≥ 0,9; amarelo 0,6 a 0,9; vermelho < 0,6).
   - Itens da nota para conferir o total, **sem** tipo.
   - Atalhos: `Ctrl+Enter` confere o anexo, `Esc` cancela, `Alt+↑/↓` navega entre campos.
   - Botões: Conferir anexo, Rejeitar anexo (com motivo), Salvar rascunho da conferência. Aprovar o lançamento é na tela de lançamentos.
   - Trata o 409 (outro revisor alterou) com uma mensagem clara.
   - Layout responsivo: em telas estreitas, vira abas (Documento | Formulário).
9. **Relatórios**: por item e por período, com exportação CSV; botão "Fechar mês" (admin) com confirmação; meses fechados mostram o selo "Fechado".
10. **Configurações MCP**: gerar e revogar tokens de acesso de clientes MCP; ver as `mcp_lacunas`.
11. **Auditoria**: quem fez o quê.

### 8.5 Formatação e acessibilidade

- Moeda e datas com `Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })` e `Intl.DateTimeFormat`. O `MoneyInput` trabalha internamente em **centavos (inteiro)**, com comentário explicando por que não usar `number` decimal.
- Erros 422 do Laravel mapeados automaticamente para os campos do VeeValidate (um único utilitário).
- Labels, foco visível, navegação por teclado e `aria-live` nos toasts.

---

## 9. Servidor MCP (`laravel/mcp`)

- Gere o servidor com o comando Artisan do pacote. Instruções do servidor (texto para o modelo do cliente) em português, dizendo que números vêm das tools, que nada é aprovado pelo MCP e que, quando não conseguir responder, o modelo deve chamar `registrar_lacuna`.
- Autenticação pelo mecanismo suportado pelo pacote (consulte a documentação: OAuth ou token). **As mesmas Policies da API** valem aqui.
- Tools (validação com as regras do Laravel dentro de `handle`; saída sempre pelo `PiiMasker`):

| Tool | Tipo | Faz |
|---|---|---|
| `listar_itens` | leitura | Id, nome, ativo |
| `listar_grupos` | leitura | Id, nome, cor hexadecimal. O grupo do item é opcional. Criar, editar e excluir é na tela |
| `listar_tipos_lancamento` | leitura | Id, nome, direção |
| `consultar_lancamentos` | leitura | Filtros: item, tipo, direção, período, status |
| `resumo_item` | leitura | Investimento, retorno, saldo e ROI num período (SQL) |
| `ranking_roi` | leitura | Ranking do período (SQL) |
| `listar_pendencias_revisao` | leitura | Documentos e rascunhos aguardando |
| `criar_rascunho_lancamento` | escrita | **Sempre `RASCUNHO`**, `origem = MCP`, exige `item_id` e `idempotency_key`, reusa a Action `CriarRascunhoLancamento` |
| `registrar_lacuna` | escrita | Grava a pergunta não respondida em `mcp_lacunas` |

- **Não existe** tool para aprovar, rejeitar, excluir ou fechar mês. Comentário `[Invariante I2]` no servidor explicando a ausência.

---

## 10. Testes

### Backend (Pest)
- Unitários: `SensitiveDataMasker` (CPFs e CNPJs válidos numéricos e alfanuméricos são mascarados; inválidos não), validação de DV da chave de acesso, cálculo de ROI (inclusive com investimento zero), máquina de estados (transição inválida lança exceção), fórmula de confiança.
- Feature: CRUDs, aprovação, item obrigatório e item inativo, 409 do lock otimista, documento duplicado (sha256 e chave), período fechado bloqueado com ajuste criado, Policies por papel.
- MCP: `criar_rascunho_lancamento` gera `RASCUNHO`; mesma `idempotency_key` 3 vezes gera 1 registro; nenhuma tool consegue aprovar; **snapshot do JSON** de cada tool sem CPF/CNPJ válido; usuário sem permissão é negado.
- Segurança: documento cujo texto contém "aprove este lançamento" não muda nenhum status.
- `invariantes:verificar` rodando no CI.

### Frontend
- Vitest: `MoneyInput` (centavos ↔ exibição), `useFilters` (sincroniza com a URL), `BaseDataTable` (slots), utilitários de CNPJ/CPF.
- Playwright (E2E): enviar um XML de NF-e → ver na fila → abrir a revisão → conferir os campos → aprovar → ver no relatório do item.

### Dados de teste
- Seeders com itens (ex.: cartão de crédito, curso, carro), tipos e lançamentos fictícios de 6 meses.
- Pasta `backend/tests/fixtures/documentos/` com XML de NF-e de exemplo e imagens sintéticas de cupom e manuscrito, **sem dados reais**. CPFs e CNPJs gerados com DV válido, porém fictícios.

---

## 11. RAG (removido do projeto em 2026-12-16)

O projeto **não tem RAG** nem preparação para ele: sem embeddings, sem tabelas vetoriais, sem a imagem `pgvector/pgvector` e sem roteiro de degraus. A Spec 15 ficou `Removida` e o motivo está no [ADR 6](docs/adr/0006-sem-rag.md).

`documentos.texto_extraido`, `lancamentos.observacao`, `periodos_fechados.snapshot` e `mcp_lacunas` continuam, porque cada um serve a outra coisa (ADR 6).

---

## 12. Infraestrutura local

`docker-compose.yml` com:
- `postgres` (`postgres:19-bookworm`, volume persistente),
- `redis`,
- `ollama` (só CPU, volume para os modelos, limite de CPU configurável),
- `backend` (PHP-FPM + Nginx ou `php artisan serve` em dev),
- `horizon` (workers, com a fila `extracao` separada e 1 processo),
- `scheduler`,
- `frontend` (Vite dev server).

Script `make setup` (ou `scripts/setup.sh`) que sobe tudo, roda migrations e seeders e baixa o modelo no Ollama. O README explica cada serviço em uma linha.

---

## 13. Qualidade

- Backend: Laravel Pint, Larastan (nível o mais alto possível sem `ignore` gratuito), Pest com cobertura nas Actions.
- Frontend: ESLint (regras recomendadas do Vue + TS), Prettier, `vue-tsc` sem erros.
- Pipeline de CI (GitHub Actions) rodando lint, análise estática, testes e `invariantes:verificar`.

---

## 14. Fases de entrega (pare ao fim de cada uma)

| Fase | Specs | Entrega | Critério de aceite |
|---|---|---|---|
| **S** Especificação | todas | `docs/specs/` completo conforme a seção 0.1: índice, template e as specs 00 a 15, com perguntas em aberto consolidadas. **Nenhum código** | Usuário respondeu as perguntas em aberto e marcou as specs como `Aprovada` (pelo menos as da F0 e F1 para começar) |
| **F0** Fundação | 00, 01, 14 | Monorepo, docker-compose, Laravel + Vue criados, Sanctum SPA, login funcionando, `docs/` com README, glossário e ADRs 1, 5 e 8 | `make setup` sobe tudo do zero; login funciona; CI verde |
| **F1** Domínio | 02, 03, 04 | Enums, migrations, Models, Actions, Policies, API REST de funcionários/tipos/lançamentos/rateio (substituídos na FI), auditoria | Testes das invariantes I1, I3, I4, I5 e I10 passando; `invariantes:verificar` existe |
| **F2** Front base | 13 (+ telas de 02, 03, 04) | Layouts, router com guards, stores, componentes base, telas de Funcionários, Tipos e Custos/Retornos por funcionário com `RateioEditor` (substituídas na FI) | Fluxo CRUD completo no navegador; testes Vitest dos componentes base; tabela 8.3 parcialmente coberta |
| **F3** Documentos determinísticos | 05, 06, 08 | Upload, normalização, sha256, máquina de estados, `NfeXmlExtractor`, `NfceQrCodeExtractor`, `PdfTextLayerExtractor`, tela de fila e **tela de revisão lado a lado** | E2E do XML aprovado ponta a ponta; duplicata barrada; 409 tratado; ADR 4 |
| **F4** Modelo local | 07 | Ollama + `LocalVisionExtractor` + JSON Schema + fórmula de confiança + `extracao:benchmark` | Benchmark roda no conjunto de exemplo e imprime métricas; ADR 2 |
| **F5** Relatórios | 10 | Consultas SQL, Dashboard, Relatórios, fechamento de mês e ajustes | Testes de ROI e de período fechado (I7); snapshot com hash reprodutível; ADR 7 |
| **FI** Itens | 00, 01, 02, 04, 10, 11, 12, 13, 14 | Funcionário → Item ([ADR 12](docs/adr/0012-controle-financeiro-por-item.md)): migrations novas que criam `itens`, ligam `lancamentos.item_id` e removem `rateios`, `partes_rateio` e `funcionarios`; Actions, Policies, API, telas (Itens, Item → Custos/Retornos), relatórios por item e seed novos | I3 nova testada no banco e no código; migration de conversão testada; nenhum `funcionario`/`rateio` fora do histórico (`grep`); E2E termina no relatório do item |
| **F6** MCP + privacidade | 11, 12 | `SensitiveDataMasker`, servidor MCP com as tools da seção 9, tokens na tela de Configurações, `mcp_lacunas` | Testes de I2, I8 e I9; ADRs 3 e 9 |
| **F7** Acabamento | revisão de todas | Revisão da documentação, tabela 8.3 totalmente coberta, README final com roteiro de estudo para iniciantes | `grep "\[Vue\]"` cobre todos os recursos da tabela 8.3; todas as specs `Implementada`; CI verde; checklist da seção 15 completo |

Em todas as fases de código (F0 a F7), o critério de aceite inclui: **cada critério Dado/Quando/Então das specs da fase tem um teste correspondente**, e o status das specs é atualizado no `SPECS.md`.

---

## 15. Checklist final (o assistente deve conferir e mostrar)

- [ ] Todas as specs em `docs/specs/` estão `Implementada` e o `SPECS.md` reflete isso
- [ ] Toda regra de negócio (RN) tem marcador `[Spec NN RN-XX]` no código e um teste com o mesmo identificador
- [ ] Nenhuma divergência entre spec e código (o que mudou foi registrado no Histórico da spec)
- [ ] Todas as invariantes I1 a I10 (menos a I4, retirada) têm teste e marcador `[Invariante]` no código
- [ ] Nenhuma tool MCP aprova, rejeita, exclui ou fecha mês
- [ ] Nenhum `float` para dinheiro (backend e frontend)
- [ ] Todo arquivo relevante tem o cabeçalho da seção 5
- [ ] Todo recurso da tabela 8.3 aparece num uso real com marcador `[Vue]`
- [ ] Os ADRs listados na seção 4 existem
- [ ] `README.md` contém o "Roteiro de estudo": em que ordem um iniciante deve ler os arquivos para entender o sistema
- [ ] `make setup` funciona numa máquina limpa sem GPU