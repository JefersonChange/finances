<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\DinheiroCast;
use App\Enums\OrigemLancamento;
use App\Enums\StatusLancamento;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\LancamentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O QUE É: um gasto ou retorno, com status de proposta (RASCUNHO) ou fato (APROVADO).
 * POR QUE EXISTE: Spec 04. É o registro central do sistema.
 * QUEM USA: Actions em app/Actions/Lancamentos (as ÚNICAS que mudam `status`), LancamentoResource,
 *   relatórios (F5) e MCP (F6).
 * CONCEITOS:
 *   - `status` NÃO está no #[Fillable]: ninguém consegue mudar o status com `update($request->all())`.
 *     Só as Actions mudam o status, atribuindo o campo explicitamente (ADR 1).
 *   - `valor` é Brick\Money\Money graças ao DinheiroCast ([Invariante I5]).
 * VEJA TAMBÉM: docs/specs/04-lancamentos-e-rateio.md, docs/adr/0001-proposta-vs-fato.md.
 *
 * @property int $id
 * @property int $tipo_id
 * @property-read Collection<int, Documento> $documentos
 * @property string $descricao
 * @property Money $valor
 * @property CarbonImmutable $data_competencia
 * @property CarbonImmutable|null $data_pagamento
 * @property OrigemLancamento $origem
 * @property StatusLancamento $status
 * @property string|null $observacao
 * @property int|null $criado_por
 * @property int|null $aprovado_por
 * @property CarbonImmutable|null $aprovado_em
 * @property int|null $desaprovado_por
 * @property CarbonImmutable|null $desaprovado_em
 * @property string|null $motivo_desaprovacao
 * @property int|null $rejeitado_por
 * @property CarbonImmutable|null $rejeitado_em
 * @property string|null $motivo_rejeicao
 * @property int|null $ajusta_lancamento_id
 * @property string|null $idempotency_key
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read TipoLancamento $tipo
 * @property-read Collection<int, Rateio> $rateios
 * @property-read Collection<int, ParteRateio> $partes
 * @property-read User|null $criador
 * @property-read User|null $aprovador
 */
#[Fillable([
    'tipo_id', 'descricao', 'valor', 'data_competencia', 'data_pagamento',
    'observacao', 'idempotency_key',
])]
class Lancamento extends Model
{
    /** @use HasFactory<LancamentoFactory> */
    use HasFactory;

    protected $table = 'lancamentos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'valor' => DinheiroCast::class,
            'data_competencia' => 'immutable_date',
            'data_pagamento' => 'immutable_date',
            'origem' => OrigemLancamento::class,
            'status' => StatusLancamento::class,
            'aprovado_em' => 'immutable_datetime',
            'desaprovado_em' => 'immutable_datetime',
            'rejeitado_em' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Documento, $this> */
    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class);
    }

    /** @return BelongsTo<TipoLancamento, $this> */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoLancamento::class, 'tipo_id');
    }

    /** @return HasMany<Rateio, $this> */
    public function rateios(): HasMany
    {
        return $this->hasMany(Rateio::class);
    }

    /**
     * Valor em reais de cada funcionário, lido da view partes_rateio (Spec 04 RN-11).
     *
     * @return HasMany<ParteRateio, $this>
     */
    public function partes(): HasMany
    {
        return $this->hasMany(ParteRateio::class);
    }

    /** @return BelongsTo<User, $this> */
    public function criador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    /** @return BelongsTo<User, $this> */
    public function aprovador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprovado_por');
    }

    /** @return BelongsTo<self, $this> */
    public function lancamentoAjustado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'ajusta_lancamento_id');
    }

    /**
     * "Foto" do lançamento para a auditoria (antes/depois). Lista explícita de campos.
     *
     * @return array<string, mixed>
     */
    public function dadosAuditaveis(): array
    {
        return [
            'tipo_id' => $this->tipo_id,
            'descricao' => $this->descricao,
            'valor' => (string) $this->valor->getAmount(),
            'data_competencia' => $this->data_competencia->toDateString(),
            'data_pagamento' => $this->data_pagamento?->toDateString(),
            'origem' => $this->origem->value,
            'status' => $this->status->value,
            'rateios' => $this->rateios()
                ->orderBy('funcionario_id')
                ->get(['funcionario_id', 'percentual'])
                ->map(fn (Rateio $r): array => ['funcionario_id' => $r->funcionario_id, 'percentual' => $r->percentual])
                ->all(),
        ];
    }

    /**
     * [Spec 04 RN-16] Filtros da lista. Cada chave é opcional.
     *
     * @param  Builder<self>  $query
     * @param  array{funcionario_id?: int|null, tipo_id?: int|null, direcao?: string|null, status?: string|null, origem?: string|null, de?: string|null, ate?: string|null, q?: string|null}  $filtros
     */
    public function scopeFiltrar(Builder $query, array $filtros): void
    {
        if (($filtros['funcionario_id'] ?? null) !== null) {
            $funcionarioId = $filtros['funcionario_id'];
            $query->whereHas('rateios', fn (Builder $r) => $r->where('funcionario_id', $funcionarioId));
        }

        if (($filtros['tipo_id'] ?? null) !== null) {
            $query->where('tipo_id', $filtros['tipo_id']);
        }

        if (($filtros['direcao'] ?? null) !== null) {
            // A direção mora no tipo (Spec 03 RN-06), então o filtro passa pela relação.
            $direcao = $filtros['direcao'];
            $query->whereHas('tipo', fn (Builder $t) => $t->where('direcao', $direcao));
        }

        if (($filtros['status'] ?? null) !== null) {
            $query->where('status', $filtros['status']);
        }

        if (($filtros['origem'] ?? null) !== null) {
            $query->where('origem', $filtros['origem']);
        }

        if (($filtros['de'] ?? null) !== null) {
            $query->where('data_competencia', '>=', $filtros['de']);
        }

        if (($filtros['ate'] ?? null) !== null) {
            $query->where('data_competencia', '<=', $filtros['ate']);
        }

        $texto = $filtros['q'] ?? null;
        if ($texto !== null && $texto !== '') {
            $query->whereRaw('lower(f_unaccent(descricao)) LIKE lower(f_unaccent(?))', ['%'.addcslashes($texto, '\\%_').'%']);
        }
    }
}
