<?php

declare(strict_types=1);

namespace App\Actions\Revisao;

use App\Models\Documento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O QUE É: o "batimento": renova a marca de revisão de quem está com a tela aberta.
 * POR QUE EXISTE: [Spec 08 RN-02] a tela chama a cada 5 min; sem batimento a marca vence em 15 min
 *   e outra pessoa não vê mais o aviso. Só renova se a marca é da própria pessoa.
 */
final class RenovarRevisao
{
    public function executar(Documento $documento, User $usuario): void
    {
        DB::table('documentos')
            ->where('id', $documento->id)
            ->where('revisando_por', $usuario->id)
            ->update(['revisando_desde' => now()]);
    }
}
