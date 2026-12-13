<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DirecaoLancamento;
use Carbon\CarbonImmutable;
use Database\Factories\TipoLancamentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * O QUE É: uma categoria de lançamento criada pelo usuário ("Salário", "Curso", "Vendas"...).
 * POR QUE EXISTE: Spec 03. A direção do lançamento vem daqui (RN-06).
 * QUEM USA: Lancamento, Actions de tipo, TipoLancamentoResource.
 * VEJA TAMBÉM: docs/specs/03-tipos-de-lancamento.md.
 *
 * @property int $id
 * @property string $nome
 * @property string $nome_normalizado
 * @property DirecaoLancamento $direcao
 * @property string|null $descricao
 * @property bool $ativo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['nome', 'nome_normalizado', 'direcao', 'descricao', 'ativo'])]
class TipoLancamento extends Model
{
    /** @use HasFactory<TipoLancamentoFactory> */
    use HasFactory;

    protected $table = 'tipos_lancamento';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'direcao' => DirecaoLancamento::class,
            'ativo' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class, 'tipo_id');
    }

    /**
     * [Spec 03 RN-02] "  Salário " → "salario": minúsculas, sem acento, sem espaços nas pontas
     * e com espaços internos repetidos reduzidos a um.
     */
    public static function normalizarNome(string $nome): string
    {
        return Str::lower(Str::squish(Str::ascii($nome)));
    }
}
