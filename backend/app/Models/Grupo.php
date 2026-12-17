<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\GrupoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * O QUE É: uma classificação opcional do item (Educação, Moradia, Alimentação, Assinaturas...).
 * POR QUE EXISTE: Spec 16. O tipo do lançamento continua classificando o movimento (custo ou
 *   retorno). O grupo só agrupa itens parecidos e carrega uma cor para a tela.
 * QUEM USA: Item, Actions de grupo, GrupoResource, DatabaseSeeder.
 * CONCEITOS:
 *   - [Decisão] ADR 13: revoga o "item sem categoria" da Spec 02 Q02.5. O grupo não é obrigatório.
 *   - A cor é hexadecimal (#RRGGBB). O painel da tela grava esse texto; o banco recusa outro formato.
 * VEJA TAMBÉM: docs/specs/16-grupos.md, docs/adr/0013-grupo-opcional-do-item.md.
 *
 * @property int $id
 * @property string $nome
 * @property string $nome_normalizado
 * @property string $cor
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['nome', 'nome_normalizado', 'cor'])]
class Grupo extends Model
{
    /** @use HasFactory<GrupoFactory> */
    use HasFactory;

    protected $table = 'grupos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Item, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /**
     * [Spec 16 RN-03] " Educação " → "educacao": a mesma regra do nome do item (Spec 02 RN-02).
     */
    public static function normalizarNome(string $nome): string
    {
        return Str::lower(Str::squish(Str::ascii($nome)));
    }

    /**
     * [Spec 16 RN-04] "#1d4ed8" → "#1D4ED8". Devolve null se não for #RRGGBB.
     * O CHECK `grupos_cor_hex` só aceita a forma maiúscula; por isso a Action grava o retorno disto.
     */
    public static function normalizarCor(string $cor): ?string
    {
        $limpa = strtoupper(trim($cor));

        return preg_match('/^#[0-9A-F]{6}$/', $limpa) === 1 ? $limpa : null;
    }
}
