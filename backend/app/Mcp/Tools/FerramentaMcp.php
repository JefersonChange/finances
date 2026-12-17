<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Exceptions\ConflitoException;
use App\Models\User;
use App\Privacidade\PiiMasker;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Fluent;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * O QUE É: a base de todas as tools do MCP. Cada tool só implementa `executar()`; o resto
 *   (usuário, erros legíveis, máscara de CPF/CNPJ) é igual para todas e fica aqui.
 * POR QUE EXISTE: garantir, num lugar só, as regras que nenhuma tool pode esquecer:
 *   - [Invariante I9] [Spec 12 RN-08] [Spec 11 RN-06(a)] TODA saída passa pelo PiiMasker, no fim,
 *     sobre o JSON já serializado: nem um campo esquecido escapa.
 *   - [Spec 12 RN-10] Erro volta como erro de tool em português, sem stack trace.
 *   - [Spec 12 RN-03c] Sem usuário ativo do MCP, nada roda.
 * QUEM USA: as 9 tools em app/Mcp/Tools.
 * CONCEITOS:
 *   - [Laravel] laravel/mcp: o pacote chama `handle()` resolvendo os parâmetros pelo container.
 *     `Response::structured()` devolve o JSON como texto E como `structuredContent` (o cliente usa o
 *     que preferir). Uma resposta com `Response::error()` vira `isError: true`.
 *   - [Spec 11, seção 9] Se o masker falhar, sai um erro genérico: nunca o texto sem máscara.
 *   - As regras de negócio NÃO ficam aqui nem nas tools: elas validam a entrada, checam a Policy e
 *     chamam as mesmas Actions e relatórios da API (CLAUDE.md, "Arquitetura").
 * VEJA TAMBÉM: app/Mcp/Servers/FinancesServer.php, docs/specs/12-servidor-mcp.md.
 */
abstract class FerramentaMcp extends Tool
{
    /** [Spec 12 RN-04] Máximo de linhas por página nas tools que listam. */
    protected const int POR_PAGINA = 50;

    /**
     * Faz o trabalho da tool e devolve os dados (já no formato Mcp*Resource).
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException entrada inválida
     * @throws AuthorizationException o usuário do MCP não tem permissão
     * @throws ConflitoException conflito de negócio (ex.: idempotency_key usada com outro conteúdo)
     */
    abstract protected function executar(Request $request, User $usuario): array;

    public function handle(Request $request, PiiMasker $masker): Response|ResponseFactory
    {
        $usuario = $request->user();

        if (! $usuario instanceof User || ! $usuario->ativo) {
            return Response::error('O MCP está sem um usuário ativo (MCP_USUARIO_EMAIL). Avise quem administra o sistema.');
        }

        try {
            $dados = $this->executar($request, $usuario);
        } catch (ValidationException $e) {
            return Response::error($this->mascararOuGenerico($masker, 'Dados inválidos. '.implode(' ', $e->validator->errors()->all())));
        } catch (AuthorizationException) {
            return Response::error("Sem permissão: o usuário do MCP tem o papel \"{$usuario->papel->value}\" e não pode fazer isto.");
        } catch (ConflitoException $e) {
            return Response::error($this->mascararOuGenerico($masker, $e->getMessage()));
        } catch (Throwable $e) {
            report($e); // o log também passa pelo masker (config/logging.php)

            return Response::error('Erro interno ao executar a ferramenta. Tente de novo; se repetir, avise quem administra o sistema.');
        }

        try {
            $json = json_encode($dados, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            /** @var array<string, mixed> $mascarado */
            $mascarado = json_decode($masker->mask($json), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            report($e);

            return Response::error('Não foi possível preparar a resposta com segurança.');
        }

        return Response::structured($mascarado);
    }

    /**
     * Valida a entrada com as regras do Laravel (Spec 12 RN-04) e devolve um Fluent: ele tem leitores
     * tipados (`integer()`, `string()`, `boolean()`, `filled()`), então ninguém lê `mixed` solto.
     *
     * @param  array<string, mixed>  $regras
     * @param  array<string, string>  $mensagens
     * @return Fluent<string, mixed>
     *
     * @throws ValidationException
     */
    protected function validar(Request $request, array $regras, array $mensagens = []): Fluent
    {
        return new Fluent($request->validate($regras, $mensagens));
    }

    /**
     * O bloco de paginação que acompanha as listas: o modelo sabe se precisa pedir a próxima página.
     *
     * @template TModel of Model
     *
     * @param  LengthAwarePaginator<int, TModel>  $pagina
     * @return array{pagina: int, ultima_pagina: int, total: int}
     */
    protected function paginacao(LengthAwarePaginator $pagina): array
    {
        return [
            'pagina' => $pagina->currentPage(),
            'ultima_pagina' => $pagina->lastPage(),
            'total' => $pagina->total(),
        ];
    }

    private function mascararOuGenerico(PiiMasker $masker, string $texto): string
    {
        try {
            return $masker->mask($texto);
        } catch (Throwable) {
            return 'Não foi possível executar a ferramenta.';
        }
    }
}
