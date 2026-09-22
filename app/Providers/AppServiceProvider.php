<?php

namespace App\Providers;

use App\Contracts\ReminderSender;
use App\Enums\Role;
use App\Models\User;
use App\Services\WhatsAppManualSender;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ReminderSender::class, WhatsAppManualSender::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerPermissions();
    }

    /**
     * Registra los Gates a partir de la matriz en config/permissions.php.
     * El rol Admin tiene acceso a todo; el resto se verifica contra la matriz.
     */
    private function registerPermissions(): void
    {
        Gate::before(function (User $user): ?bool {
            return $user->role === Role::Admin ? true : null;
        });

        foreach (config('permissions.abilities', []) as $ability) {
            Gate::define($ability, fn (User $user): bool => $user->hasPermission($ability));
        }
    }
}
