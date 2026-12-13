<?php

declare(strict_types=1);

namespace App\Actions\Revisao;

use App\Models\Documento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: tira a marca de revisão quando a pessoa sai da tela.
 * POR QUE EXISTE: [Spec 08 RN-03] quem abrir a nota em seguida não vê um aviso falso. Só apaga a
 *   marca da própria pessoa (quem assumiu depois não perde a dele).
 */
final class LiberarRevisao
{
    public function executar(Documento $documento, User $usuario): void
    {
        DB::table('documentos')
            ->where('id', $documento->id)
            ->where('revisando_por', $usuario->id)
            ->update(['revisando_por' => null, 'revisando_desde' => null]);
    }
}
