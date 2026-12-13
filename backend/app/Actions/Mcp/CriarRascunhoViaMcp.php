<?php

declare(strict_types=1);

namespace App\Actions\Mcp;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Actions\Lancamentos\CriarRascunhoLancamento;
use App\Data\DadosLancamento;
use App\Enums\OrigemLancamento;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: cria um rascunho de lançamento pedido por um cliente MCP.
 * POR QUE EXISTE: [Spec 12 RN-06] o MCP propõe, um humano aprova (ADR 1). Esta Action só junta
 *   duas coisas: a porta única de rascunhos (CriarRascunhoLancamento, com `origem = MCP`) e a
 *   auditoria própria do MCP (`mcp.rascunho_criado`, RN-12).
 * QUEM USA: App\Mcp\Tools\CriarRascunhoLancamento.
 * CONCEITOS:
 *   - [Invariante I2] O status vem SEMPRE da Action de rascunho (RASCUNHO). Não existe parâmetro de
 *     status aqui nem na tool; nada neste caminho grava `aprovado_por` (I1).
 *   - Idempotência (Spec 04 RN-13): a mesma `idempotency_key` devolve o mesmo rascunho. A auditoria
 *     registra toda chamada, com `novo = false` quando foi só uma repetição.
 *   - [Laravel] Transação aninhada: CriarRascunhoLancamento abre a própria transação; dentro desta,
 *     o Laravel usa um SAVEPOINT, então um erro lá dentro desfaz só a parte de dentro.
 * VEJA TAMBÉM: app/Actions/Lancamentos/CriarRascunhoLancamento.php, docs/adr/0001-proposta-vs-fato.md.
 */
final class CriarRascunhoViaMcp
{
    public function __construct(
        private readonly CriarRascunhoLancamento $criarRascunho,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function executar(DadosLancamento $dados, User $usuario): Lancamento
    {
        return DB::transaction(function () use ($dados, $usuario): Lancamento {
            $lancamento = $this->criarRascunho->executar($dados, OrigemLancamento::Mcp, $usuario);

            $this->auditoria->executar('mcp.rascunho_criado', $lancamento, $usuario, [
                'novo' => $lancamento->wasRecentlyCreated,
            ]);

            return $lancamento;
        });
    }
}
