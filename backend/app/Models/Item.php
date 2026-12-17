<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * O QUE É: algo que a pessoa controla financeiramente: um cartão de crédito, um curso, um carro,
 *   um contrato. Cada lançamento (custo ou retorno) pertence a um item.
 * POR QUE EXISTE: Spec 02. [Decisão] ADR 12: o sistema deixou de ser "por funcionário" e passou a
 *   ser um controle financeiro por item, para pessoa física ou jurídica.
 *   Não confundir com User (quem OPERA o sistema) nem com "item da nota" (uma linha do comprovante,
 *   `ExtractionResult.itens[]`).
 * QUEM USA: Actions de item, Lancamento, ItemResource, relatórios.
 * CONCEITOS:
 *   - O item NÃO tem direção: aceita custos e retornos (Spec 02 RN-03). Quem tem direção é o tipo.
 *   - [Decisão] ADR 13: o item pode ter um grupo, e esse vínculo é opcional (Spec 16 RN-01).
 *   - [Laravel] Local scope (`scopeFiltrar`): filtros reutilizáveis chamados como `Item::filtrar(...)`.
 * VEJA TAMBÉM: docs/specs/02-itens.md, docs/specs/16-grupos.md, docs/adr/0012-controle-financeiro-por-item.md.
 *
 * @property int $id
 * @property string $nome
 * @property string $nome_normalizado
 * @property string|null $descricao
 * @property bool $ativo
 * @property int|null $grupo_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['nome', 'nome_normalizado', 'descricao', 'ativo', 'grupo_id'])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    protected $table = 'itens';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Lancamento, $this> */
    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }

    /**
     * [Spec 16 RN-01] Null quando o item não está em nenhum grupo.
     *
     * @return BelongsTo<Grupo, $this>
     */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    /**
     * [Spec 02 RN-02] " Cartão  Nubank " → "cartao nubank": a mesma regra dos tipos (Spec 03 RN-02).
     */
    public static function normalizarNome(string $nome): string
    {
        return Str::lower(Str::squish(Str::ascii($nome)));
    }

    /**
     * "Foto" do item para a auditoria (antes/depois). Lista explícita de campos.
     *
     * @return array<string, mixed>
     */
    public function dadosAuditaveis(): array
    {
        return [
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'ativo' => $this->ativo,
            'grupo_id' => $this->grupo_id,
        ];
    }

    /**
     * [Spec 02 RN-06] Filtros da lista. Cada chave é opcional.
     *
     * @param  Builder<self>  $query
     * @param  array{nome?: string|null, ativo?: bool|null}  $filtros
     */
    public function scopeFiltrar(Builder $query, array $filtros): void
    {
        $nome = $filtros['nome'] ?? null;
        if ($nome !== null && $nome !== '') {
            // f_unaccent + lower dos dois lados: "manutencao" acha "Manutenção" (índice itens_nome_busca_idx).
            $query->whereRaw('lower(f_unaccent(nome)) LIKE lower(f_unaccent(?))', ['%'.addcslashes($nome, '\\%_').'%']);
        }

        if (($filtros['ativo'] ?? null) !== null) {
            $query->where('ativo', $filtros['ativo']);
        }
    }
}
