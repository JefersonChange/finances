<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Revisao\AprovarDocumento;
use App\Actions\Revisao\CopiarCamposParaLancamento;
use App\Actions\Revisao\IniciarRevisao;
use App\Actions\Revisao\LiberarRevisao;
use App\Actions\Revisao\RejeitarDocumento;
use App\Actions\Revisao\RenovarRevisao;
use App\Actions\Revisao\SalvarRevisao;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documentos\AprovarDocumentoRequest;
use App\Http\Requests\Documentos\CopiarParaLancamentoRequest;
use App\Http\Requests\Documentos\RejeitarDocumentoRequest;
use App\Http\Requests\Documentos\SalvarRevisaoRequest;
use App\Http\Resources\DocumentoResource;
use App\Models\Documento;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * O QUE É: endpoints da tela de revisão lado a lado (Spec 08 seção 7).
 * POR QUE EXISTE: controller fino; regras em app/Actions/Revisao.
 *   [Invariante I1] Aprovar usa SEMPRE o usuário autenticado da requisição.
 */
final class RevisaoDocumentoController extends Controller
{
    /** POST /documentos/{id}/revisao/iniciar {assumir?} → 200 {documento, outro_revisor}. */
    public function iniciar(Request $request, Documento $documento, IniciarRevisao $iniciar): JsonResponse
    {
        Gate::authorize('revisar', $documento);
        $resultado = $iniciar->executar($documento, $this->usuario($request), $request->boolean('assumir'));

        return response()->json([
            'documento' => (new DocumentoResource($resultado['documento']->load(['remetente', 'revisor', 'paginasGeradas', 'lancamento.tipo'])))->comDetalhe()->resolve($request),
            'outro_revisor' => $resultado['outro_revisor'],
        ]);
    }

    /** POST /documentos/{id}/revisao/batimento → 204. */
    public function batimento(Request $request, Documento $documento, RenovarRevisao $renovar): Response
    {
        Gate::authorize('revisar', $documento);
        $renovar->executar($documento, $this->usuario($request));

        return response()->noContent();
    }

    /** POST /documentos/{id}/revisao/liberar → 204. */
    public function liberar(Request $request, Documento $documento, LiberarRevisao $liberar): Response
    {
        Gate::authorize('revisar', $documento);
        $liberar->executar($documento, $this->usuario($request));

        return response()->noContent();
    }

    /** PUT /documentos/{id}/revisao {version, dados} → 200 {version} · 409. */
    public function salvar(SalvarRevisaoRequest $request, Documento $documento, SalvarRevisao $salvar): JsonResponse
    {
        /** @var array<string, mixed> $dados */
        $dados = (array) $request->input('dados', []);
        $documento = $salvar->executar($documento, $this->usuario($request), $request->integer('version'), $dados);

        return response()->json(['version' => $documento->version]);
    }

    /** POST /documentos/{id}/revisao/aprovar → 200 {documento} · 409 · 422. Não cria lançamento. */
    public function aprovar(AprovarDocumentoRequest $request, Documento $documento, AprovarDocumento $aprovar): JsonResponse
    {
        $resultado = $aprovar->executar(
            $documento,
            $this->usuario($request),
            $request->integer('version'),
            $request->campos(),
        );

        return response()->json([
            'documento' => (new DocumentoResource($resultado['documento']->load(['remetente', 'lancamento.tipo'])))->resolve($request),
        ]);
    }

    /** POST /documentos/{id}/revisao/copiar-para-lancamento → 204 · 409 · 422. */
    public function copiarParaLancamento(
        CopiarParaLancamentoRequest $request,
        Documento $documento,
        CopiarCamposParaLancamento $copiar,
    ): Response {
        $copiar->executar(
            $documento,
            $this->usuario($request),
            $request->integer('version'),
            $request->quais(),
            $request->valores(),
        );

        return response()->noContent();
    }

    /** POST /documentos/{id}/revisao/rejeitar {version, motivo} → 200 · 409 · 422. */
    public function rejeitar(RejeitarDocumentoRequest $request, Documento $documento, RejeitarDocumento $rejeitar): DocumentoResource
    {
        $documento = $rejeitar->executar($documento, $this->usuario($request), $request->integer('version', $documento->version), $request->string('motivo')->toString());

        return new DocumentoResource($documento->load('remetente'));
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
