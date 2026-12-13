<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PeriodoFechado;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O QUE É: formato JSON de um mês fechado (Spec 10 seção 7).
 * CONCEITOS: o snapshot completo não vai na lista (pode ser grande); a tela mostra o selo, quem
 *   fechou, quando e o hash (curto na tela, completo no tooltip).
 *
 * @mixin PeriodoFechado
 */
final class PeriodoFechadoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'competencia' => $this->competencia->format('Y-m'),
            'fechado_por' => $this->fechado_por,
            'fechado_em' => $this->fechado_em->toIso8601String(),
            'snapshot_hash' => $this->snapshot_hash,
        ];
    }
}
