<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O QUE É: uma linha do rateio: "o funcionário X recebe P% deste lançamento".
 * POR QUE EXISTE: Spec 04 RN-07 a RN-10.
 * QUEM USA: Lancamento::rateios(), Actions de lançamento (que trocam todas as linhas de uma vez).
 * CONCEITOS:
 *   - `percentual` é lido como STRING ("33.33") pelo cast `decimal:2`, nunca como float (I5).
 *   - A tabela tem chave primária composta (lancamento_id, funcionario_id), que o Eloquent não
 *     suporta para UPDATE de uma linha. Por isso as Actions nunca editam uma linha: apagam todas
 *     as linhas do lançamento e gravam a lista nova.
 * VEJA TAMBÉM: app/Actions/Lancamentos/ValidarRateio.php.
 *
 * @property int $lancamento_id
 * @property int $funcionario_id
 * @property string $percentual
 * @property-read Funcionario $funcionario
 */
#[Fillable(['lancamento_id', 'funcionario_id', 'percentual'])]
class Rateio extends Model
{
    protected $table = 'rateios';

    public $incrementing = false;

    public $timestamps = false;

    /** Sem chave primária simples (ver CONCEITOS). */
    protected $primaryKey = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['percentual' => 'decimal:2'];
    }

    /** @return BelongsTo<Funcionario, $this> */
    public function funcionario(): BelongsTo
    {
        return $this->belongsTo(Funcionario::class);
    }

    /** @return BelongsTo<Lancamento, $this> */
    public function lancamento(): BelongsTo
    {
        return $this->belongsTo(Lancamento::class);
    }
}
