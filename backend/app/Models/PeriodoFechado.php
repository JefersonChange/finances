<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * O QUE É: um mês fechado pelo admin (congelado).
 * POR QUE EXISTE: [Invariante I7] nada com competência num mês fechado muda; correção vira AJUSTE.
 *   Na F1 só a CONSULTA "este mês está fechado?" é usada (Spec 04 RN-14, RN-15, RN-17).
 *   A ação de fechar, o snapshot e o trigger chegam na F5 (Spec 10).
 * QUEM USA: Actions de lançamento.
 * VEJA TAMBÉM: database/migrations/2026_12_13_100300_create_periodos_fechados_table.php.
 *
 * @property CarbonImmutable $competencia
 * @property int $fechado_por
 * @property CarbonImmutable $fechado_em
 * @property array<string, mixed> $snapshot
 * @property string $snapshot_hash
 */
class PeriodoFechado extends Model
{
    protected $table = 'periodos_fechados';

    protected $primaryKey = 'competencia';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'competencia' => 'immutable_date',
            'fechado_em' => 'immutable_datetime',
            'snapshot' => 'array',
        ];
    }

    /** O mês da data está fechado? Qualquer dia do mês serve: 15/03 olha o registro de 01/03. */
    public static function estaFechado(CarbonInterface $data): bool
    {
        return self::query()
            ->where('competencia', $data->toImmutable()->startOfMonth()->toDateString())
            ->exists();
    }
}
