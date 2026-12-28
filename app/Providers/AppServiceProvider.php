<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        Model::preventLazyLoading(! $this->app->isProduction());

        Gate::define(
            'manage-staff',
            fn (User|Customer $actor): bool => $actor instanceof User && $actor->is_active && $actor->role === Role::Admin,
        );
    }
}
