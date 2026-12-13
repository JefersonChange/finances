<?php

declare(strict_types=1);

namespace App\Actions\Revisao;

use App\Actions\Documentos\DocumentoStateMachine;
use App\Enums\StatusDocumento;
use App\Exceptions\TransicaoInvalidaException;
use App\Exceptions\VersaoDesatualizadaException;
use App\Models\Documento;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: confere o comprovante anexo: grava os campos finais e marca o documento APROVADO.
 * POR QUE EXISTE: [Spec 08 RN-10] [ADR 11] conferir o anexo NÃO cria nem aprova lançamento (I1).
 * QUEM USA: RevisaoDocumentoController::aprovar.
 * CONCEITOS:
 *   - `extracao.final` guarda extraído vs. conferido: taxa de correção humana (RN-14).
 *   - Tipo e rateio ficam no lançamento dono; esta Action não os toca.
 */
final class AprovarDocumento
{
    public function __construct(private readonly DocumentoStateMachine $maquina) {}

    /**
     * @param  array<string, string|null>  $campos
     * @return array{documento: Documento}
     */
    public function executar(Documento $documento, User $usuario, int $version, array $campos): array
    {
        if (! $documento->status->revisavel()) {
            throw new TransicaoInvalidaException('Este documento não está mais em revisão.');
        }
        if ($documento->version !== $version) {
            throw new VersaoDesatualizadaException($documento->version, $documento->revisor?->name);
        }
        if (Decimal::dinheiro($campos['valor_total'] ?? null) === null) {
            throw ValidationException::withMessages(['campos.valor_total' => 'Informe o valor total da nota.']);
        }

        return DB::transaction(function () use ($documento, $usuario, $version, $campos): array {
            $extracao = $documento->extracao ?? [];
            $extracao['final'] = [
                'aprovado_por' => $usuario->id,
                'aprovado_em' => now()->toIso8601String(),
                'campos' => $this->camposFinais($extracao, $campos),
            ];

            $documento = $this->maquina->executar($documento, StatusDocumento::Aprovado, $usuario, $version, [
                'extracao' => $extracao,
                'revisando_por' => null,
                'revisando_desde' => null,
            ]);

            return ['documento' => $documento];
        });
    }

    /**
     * @param  array<string, mixed>  $extracao
     * @param  array<string, string|null>  $campos
     * @return array<string, array{extraido: string|null, final: string|null, fonte: string|null}>
     */
    private function camposFinais(array $extracao, array $campos): array
    {
        /** @var array<string, array{valor?: string|null, fonte?: string}> $extraidos */
        $extraidos = is_array($extracao['campos'] ?? null) ? $extracao['campos'] : [];
        $resultado = [];
        foreach (array_unique([...array_keys($extraidos), ...array_keys($campos)]) as $nome) {
            $resultado[$nome] = [
                'extraido' => $extraidos[$nome]['valor'] ?? null,
                'final' => $campos[$nome] ?? null,
                'fonte' => $extraidos[$nome]['fonte'] ?? null,
            ];
        }

        return $resultado;
    }
}
