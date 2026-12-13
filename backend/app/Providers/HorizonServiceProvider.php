<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\PapelUsuario;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        // Painel do Horizon (/horizon) só para admin (Spec 14, seção 8): ele mostra dados dos jobs.
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user?->temPapel(PapelUsuario::Admin) ?? false);
    }
}
