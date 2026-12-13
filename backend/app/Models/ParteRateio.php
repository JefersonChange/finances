<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\DinheiroCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * O QUE É: model SOMENTE LEITURA da view `partes_rateio`: quanto, em reais, cada funcionário
 *   recebe de cada lançamento.
 * POR QUE EXISTE: [Spec 04 RN-11, ADR 5] a divisão com a sobra de centavos é calculada no SQL,
 *   num lugar só; o PHP só lê o resultado.
 * QUEM USA: Lancamento::partes(), LancamentoResource, LinhaDoTempoFuncionario.
 * VEJA TAMBÉM: database/migrations/2026_12_13_100510_create_partes_rateio_view.php.
 *
 * @property int $lancamento_id
 * @property int $funcionario_id
 * @property string $percentual
 * @property Money $valor_parte
 */
class ParteRateio extends Model
{
    protected $table = 'partes_rateio';

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'percentual' => 'decimal:2',
            'valor_parte' => DinheiroCast::class,
        ];
    }

    /** Uma view não se grava: tentar salvar é bug e precisa aparecer na hora. */
    protected static function booted(): void
    {
        static::saving(fn () => throw new LogicException('partes_rateio é uma view somente leitura.'));
        static::deleting(fn () => throw new LogicException('partes_rateio é uma view somente leitura.'));
    }

    /** @return BelongsTo<Funcionario, $this> */
    public function funcionario(): BelongsTo
    {
        return $this->belongsTo(Funcionario::class);
    }
}
