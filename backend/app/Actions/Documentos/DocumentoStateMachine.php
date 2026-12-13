<?php

declare(strict_types=1);

namespace App\Actions\Documentos;

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Enums\PapelUsuario;
use App\Enums\StatusDocumento as S;
use App\Exceptions\TransicaoInvalidaException;
use App\Exceptions\VersaoDesatualizadaException;
use App\Models\Documento;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: a ÚNICA porta para mudar o `status` de um documento (Spec 05 RN-07).
 * POR QUE EXISTE: transições inválidas (RECEBIDO → APROVADO) ficam impossíveis num lugar só, e
 *   cada mudança incrementa `version` (lock otimista, Spec 08 RN-04) e vira auditoria (RN-09).
 * QUEM USA: Jobs (via Actions de normalização/extração) e Actions humanas (revisão, reprocessar,
 *   reabrir).
 * CONCEITOS:
 *   - [Invariante I1] Duas portas separadas. `peloSistema()` só conhece as transições de Job e
 *     não chega a APROVADO/REJEITADO. `executar()` EXIGE um User: não existe caminho de Job para
 *     aprovar.
 *   - Lock otimista: `UPDATE ... WHERE id = ? AND version = ?`. Se outra pessoa mudou antes, nenhuma
 *     linha é atualizada → 409 (VersaoDesatualizadaException).
 *   - Reabrir (REJEITADO → AGUARDANDO_REVISAO) é só para admin (RN-11).
 * VEJA TAMBÉM: tests/Unit/DocumentoStateMachineTest.php, tests/Arch/StatusDocumentoSoPelaMaquinaTest.php.
 */
final class DocumentoStateMachine
{
    /** Transições que os Jobs podem fazer. */
    private const SISTEMA = [
        'RECEBIDO' => ['NORMALIZANDO'],
        'NORMALIZANDO' => ['EXTRAINDO', 'FALHA'],
        'EXTRAINDO' => ['AGUARDANDO_REVISAO', 'FALHA'],
    ];

    /** Transições que só uma pessoa faz. */
    private const HUMANAS = [
        'AGUARDANDO_REVISAO' => ['APROVADO', 'REJEITADO'],
        'FALHA' => ['APROVADO', 'REJEITADO', 'RECEBIDO'],
        'REJEITADO' => ['AGUARDANDO_REVISAO'],
    ];

    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public static function permitida(S $de, S $para, bool $humano): bool
    {
        $tabela = $humano ? self::HUMANAS : self::SISTEMA;

        return in_array($para->value, $tabela[$de->value] ?? [], true);
    }

    /**
     * Transição feita por Job. Usa a versão atual do banco (Job não tem tela aberta).
     *
     * @param  array<string, mixed>  $campos  colunas extras gravadas junto (erro, extracao...)
     */
    public function peloSistema(Documento $documento, S $para, array $campos = []): Documento
    {
        $documento->refresh();
        if (! self::permitida($documento->status, $para, false)) {
            throw new TransicaoInvalidaException("Transição inválida pelo sistema: {$documento->status->value} → {$para->value}.");
        }

        return $this->gravar($documento, $documento->version, $para, $campos, null);
    }

    /**
     * Transição feita por uma pessoa, conferindo a versão que ela viu na tela.
     *
     * @param  array<string, mixed>  $campos
     */
    public function executar(Documento $documento, S $para, User $ator, int $versionEsperada, array $campos = []): Documento
    {
        $documento->refresh();
        if ($documento->version !== $versionEsperada) {
            throw new VersaoDesatualizadaException($documento->version, $documento->revisor?->name);
        }
        if (! self::permitida($documento->status, $para, true)) {
            throw new TransicaoInvalidaException("Não é possível mudar de {$documento->status->value} para {$para->value}.");
        }
        if ($documento->status === S::Rejeitado && ! $ator->temPapel(PapelUsuario::Admin)) {
            throw new AuthorizationException('Só admin reabre documento rejeitado.');
        }

        return $this->gravar($documento, $versionEsperada, $para, $campos, $ator);
    }

    /**
     * Grava outros campos (rascunho da revisão, marca de revisando) sem mudar o status, mas
     * incrementando a versão (Spec 08 RN-04: salvar também é uma escrita concorrente).
     *
     * @param  array<string, mixed>  $campos
     */
    public function salvarComVersao(Documento $documento, int $versionEsperada, array $campos): Documento
    {
        return $this->gravar($documento, $versionEsperada, null, $campos, null, auditar: false);
    }

    /** @param  array<string, mixed>  $campos */
    private function gravar(Documento $documento, int $version, ?S $para, array $campos, ?User $ator, bool $auditar = true): Documento
    {
        $de = $documento->status;
        $valores = array_map(
            fn (mixed $v): mixed => is_array($v) ? json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $v,
            $campos,
        );
        if ($para !== null) {
            $valores['status'] = $para->value;
        }
        $valores['version'] = $version + 1;
        $valores['updated_at'] = now();

        $afetadas = DB::table('documentos')
            ->where('id', $documento->id)
            ->where('version', $version)
            ->update($valores);

        if ($afetadas === 0) {
            $documento->refresh();
            throw new VersaoDesatualizadaException($documento->version, $documento->revisor?->name);
        }

        $documento->refresh();

        if ($auditar && $para !== null) {
            // [Spec 05 RN-09] Sem conteúdo do documento: só o estado e o código do erro.
            $this->auditoria->executar('documento.'.strtolower($para->value), $documento, $ator, [
                'de' => $de->value,
                'para' => $para->value,
                'erro' => $documento->erro['codigo'] ?? null,
            ]);
        }

        return $documento;
    }
}
