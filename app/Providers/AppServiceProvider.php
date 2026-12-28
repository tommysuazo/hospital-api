<?php

namespace App\Providers;

use App\Models\AuditEvent;
use App\Models\MedicalResult;
use App\Models\User;
use App\Policies\PermissionPolicy;
use App\Policies\RolePolicy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);

        Gate::before(function (Authenticatable $account, string $ability, array $arguments): ?bool {
            if (! ($account instanceof User && $account->hasRole('super-admin'))) {
                return null;
            }

            $target = $arguments[0] ?? null;
            if (in_array($target, [User::class, Role::class, Permission::class, AuditEvent::class], true)
                || $target instanceof User || $target instanceof Role || $target instanceof Permission || $target instanceof AuditEvent) {
                return null;
            }

            $medicalResult = $target === MedicalResult::class || $target instanceof MedicalResult;
            if ($medicalResult && in_array($ability, ['uploadDocuments', 'publish'], true)) {
                return null;
            }

            return true;
        });
    }
}
