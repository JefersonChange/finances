<?php

declare(strict_types=1);

/*
 * O QUE É: configuração do spatie/laravel-activitylog, o pacote por trás da trilha de auditoria.
 * POR QUE EXISTE: Spec 01 RN-09/RN-10. Só o necessário foi mantido; o resto usa o padrão do pacote.
 * QUEM USA: App\Actions\Auditoria\RegistrarAuditoria.
 * VEJA TAMBÉM: app/Models/Auditoria.php, docs/specs/01-autenticacao-e-papeis.md.
 */

use App\Models\Auditoria;
use Spatie\Activitylog\Actions\CleanActivityLogAction;
use Spatie\Activitylog\Actions\LogActivityAction;

return [
    'enabled' => (bool) env('ACTIVITYLOG_ENABLED', true),

    // [Spec 01 RN-10] Auditoria não é apagada. O comando `activitylog:clean` do pacote NÃO é
    // agendado; este valor só existiria para ele, e o model Auditoria bloqueia a exclusão.
    'clean_after_days' => 36500,

    'default_log_name' => 'auditoria',

    'default_auth_driver' => null,

    'include_soft_deleted_subjects' => false,

    // [Decisão] Model próprio para usar a tabela `auditoria` (nome em português, Spec 01 seção 6)
    // e impedir edição/exclusão (RN-10).
    'activity_model' => Auditoria::class,

    // [Spec 02 RN-08, Spec 01 RN-11] Nunca entram na auditoria, de nenhum model.
    'default_except_attributes' => ['cpf', 'cpf_hash', 'password', 'remember_token'],

    // Gravação síncrona: o registro de auditoria entra na mesma transação da operação.
    'buffer' => [
        'enabled' => false,
    ],

    'actions' => [
        'log_activity' => LogActivityAction::class,
        'clean_log' => CleanActivityLogAction::class,
    ],
];
