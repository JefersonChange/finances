<?php

declare(strict_types=1);

namespace App\Actions\Revisao;

use App\Actions\Documentos\DocumentoStateMachine;
use App\Actions\Lancamentos\AprovarLancamento;
use App\Actions\Lancamentos\CriarRascunhoLancamento;
use App\Data\DadosLancamento;
use App\Data\LancamentoDaRevisao;
use App\Enums\OrigemLancamento;
use App\Enums\StatusDocumento;
use App\Exceptions\TransicaoInvalidaException;
use App\Exceptions\VersaoDesatualizadaException;
use App\Models\Documento;
use App\Models\User;
use App\Support\Decimal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O QUE É: aprovar a revisão de um documento: cria e aprova os lançamentos e fecha o documento.
 * POR QUE EXISTE: [Spec 08 RN-08, RN-10] é o momento em que a proposta vira fato.
 * QUEM USA: RevisaoDocumentoController::aprovar.
 * CONCEITOS:
 *   - TUDO numa transação: confere a version (RN-04), cria cada lançamento com
 *     CriarRascunhoLancamento (origem DOCUMENTO) e aprova com AprovarLancamento usando a pessoa
 *     autenticada [Invariante I1], muda o documento para APROVADO e grava `extracao.final`. Se o 3º
 *     lançamento tiver rateio inválido, nem o 1º fica gravado.
 *   - Reuso: as regras de rateio (I3/I4) e de mês fechado (I7, 409) são as das Actions da Spec 04;
 *     nada é reescrito aqui. Os erros 422 delas ganham o prefixo `lancamentos.N.` para a tela
 *     mostrar no bloco certo.
 *   - [Spec 08 RN-08] Σ lançamentos ≤ total da nota; se for menor, itens ignorados com motivo.
 *   - `extracao.final` guarda o valor final de cada campo AO LADO do extraído: é a base da taxa de
 *     correção humana (RN-14, Dashboard na F5).
 */
final class AprovarDocumento
{
    public function __construct(
        private readonly DocumentoStateMachine $maquina,
        private readonly CriarRascunhoLancamento $criar,
        private readonly AprovarLancamento $aprovar,
    ) {}

    /**
     * @param  array<string, string|null>  $campos  valores finais do cabeçalho (valor_total, emitente_cnpj...)
     * @param  list<LancamentoDaRevisao>  $lancamentos
     * @param  list<array{indice: int, motivo: string}>  $ignorados
     * @return array{documento: Documento, lancamentos: list<int>}
     */
    public function executar(Documento $documento, User $usuario, int $version, array $campos, array $lancamentos, array $ignorados): array
    {
        if (! $documento->status->revisavel()) {
            throw new TransicaoInvalidaException('Este documento não está mais em revisão.');
        }
        if ($documento->version !== $version) {
            throw new VersaoDesatualizadaException($documento->version, $documento->revisor?->name);
        }
        if ($lancamentos === []) {
            throw ValidationException::withMessages(['lancamentos' => 'Inclua pelo menos um lançamento.']);
        }

        $this->conferirSoma($documento, $campos, $lancamentos, $ignorados);

        return DB::transaction(function () use ($documento, $usuario, $version, $campos, $lancamentos, $ignorados): array {
            $ids = [];
            foreach ($lancamentos as $i => $l) {
                try {
                    $rascunho = $this->criar->executar(new DadosLancamento(
                        tipoId: $l->tipoId,
                        descricao: $l->descricao,
                        valor: $l->valor,
                        dataCompetencia: $l->dataCompetencia,
                        rateios: $l->rateios,
                        documentoId: $documento->id,
                    ), OrigemLancamento::Documento, $usuario);
                    // [Invariante I1] Aprovado pela pessoa que clicou em "Aprovar" na revisão.
                    $this->aprovar->executar($rascunho, $usuario);
                } catch (ValidationException $e) {
                    /** @var array<string, array<int, string>> $erros */
                    $erros = $e->errors();
                    throw ValidationException::withMessages($this->prefixar($erros, "lancamentos.{$i}."));
                }
                $ids[] = $rascunho->id;
            }

            $extracao = $documento->extracao ?? [];
            $extracao['final'] = [
                'aprovado_por' => $usuario->id,
                'aprovado_em' => now()->toIso8601String(),
                'campos' => $this->camposFinais($extracao, $campos),
                'ignorados' => $ignorados,
            ];

            $documento = $this->maquina->executar($documento, StatusDocumento::Aprovado, $usuario, $version, [
                'extracao' => $extracao,
                'revisando_por' => null,
                'revisando_desde' => null,
            ]);

            return ['documento' => $documento, 'lancamentos' => $ids];
        });
    }

    /**
     * @param  array<string, string|null>  $campos
     * @param  list<LancamentoDaRevisao>  $lancamentos
     * @param  list<array{indice: int, motivo: string}>  $ignorados
     */
    private function conferirSoma(Documento $documento, array $campos, array $lancamentos, array $ignorados): void
    {
        $total = Decimal::dinheiro($campos['valor_total'] ?? null);
        if ($total === null) {
            throw ValidationException::withMessages(['campos.valor_total' => 'Informe o valor total da nota.']);
        }

        $soma = BigDecimal::zero();
        foreach ($lancamentos as $l) {
            $soma = $soma->plus($l->valor->getAmount());
        }
        $totalNota = BigDecimal::of($total);

        if ($soma->isGreaterThan($totalNota)) {
            throw ValidationException::withMessages([
                'lancamentos' => "A soma dos lançamentos (R$ {$soma}) passa do total da nota (R$ {$totalNota}).",
            ]);
        }

        if ($soma->isLessThan($totalNota) && $ignorados === []) {
            throw ValidationException::withMessages([
                'ignorados' => 'Os lançamentos somam menos que o total da nota: marque os itens não lançados como ignorados, com motivo.',
            ]);
        }

        // Nos modos "por item" e "agrupado", todo item precisa estar num lançamento ou ignorado.
        $cobertos = array_merge(...array_map(fn (LancamentoDaRevisao $l): array => $l->itensIndices, $lancamentos));
        $itens = $documento->extracao['itens'] ?? [];
        $quantidadeItens = is_array($itens) ? count($itens) : 0;
        if ($cobertos !== [] && $quantidadeItens > 0) {
            $ignoradosIndices = array_column($ignorados, 'indice');
            for ($i = 0; $i < $quantidadeItens; $i++) {
                if (! in_array($i, $cobertos, true) && ! in_array($i, $ignoradosIndices, true)) {
                    throw ValidationException::withMessages([
                        "itens.{$i}" => 'O item '.($i + 1).' não está em nenhum lançamento: inclua ou marque como ignorado.',
                    ]);
                }
            }
        }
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

    /**
     * @param  array<string, array<int, string>>  $erros
     * @return array<string, array<int, string>>
     */
    private function prefixar(array $erros, string $prefixo): array
    {
        $resultado = [];
        foreach ($erros as $chave => $mensagens) {
            $resultado[$prefixo.$chave] = $mensagens;
        }

        return $resultado;
    }
}
