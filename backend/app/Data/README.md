# app/Data

**O que pertence aqui:** objetos de entrada tipados e imutáveis (`final readonly class`) que as Actions recebem: `DadosLancamento`, `LinhaRateio`, `DadosFuncionario`, `DadosTipoLancamento`.

**Por quê:** cada porta de entrada (formulário, documento, MCP, recorrência) monta o mesmo objeto e chama a mesma Action. O PHPStan confere os tipos, e quem lê sabe quais campos existem sem caçar chaves num array.

**O que não pertence aqui:** lógica. Dinheiro já chega como `Brick\Money\Money`, nunca `float` ([Invariante I5]).

**Exemplo:** `SalvarLancamentoRequest::paraDados()` transforma o JSON validado num `DadosLancamento`.
