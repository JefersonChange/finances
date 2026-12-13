<?php

declare(strict_types=1);

namespace App\Models;

use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * O QUE É: um registro da trilha de auditoria ("quem fez o quê, quando, em qual registro").
 * POR QUE EXISTE: Spec 01 RN-09 e RN-10.
 * QUEM USA: App\Actions\Auditoria\RegistrarAuditoria (grava), AuditoriaController (lê).
 * CONCEITOS:
 *   - Estende o model do spatie/laravel-activitylog só para trocar o nome da tabela para
 *     `auditoria` (config/activitylog.php → activity_model aponta para esta classe).
 *   - [Spec 01 RN-10] Registros não são editados nem apagados pela aplicação: os eventos
 *     `updating` e `deleting` lançam exceção. Não existe rota de edição.
 * VEJA TAMBÉM: database/migrations/2026_12_13_100600_create_auditoria_table.php.
 */
class Auditoria extends Activity
{
    protected $table = 'auditoria';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Registros de auditoria não podem ser editados (Spec 01 RN-10).'));
        static::deleting(fn () => throw new LogicException('Registros de auditoria não podem ser apagados (Spec 01 RN-10).'));
    }
}
