<?php

namespace App\Providers;

use App\Actions\Attachments\StoreMessageAttachments;
use App\Actions\Tickets\RecordTicketEvent;
use App\Contracts\Attachments\StoresMessageAttachments;
use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\Role;
use App\Http\Controllers\StaffAuth\FilamentLogoutController;
use App\Models\Customer;
use App\Models\User;
use Filament\Auth\Http\Controllers\LogoutController as BaseFilamentLogoutController;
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
        $this->app->bind(StoresMessageAttachments::class, StoreMessageAttachments::class);
        $this->app->bind(RecordsTicketEvents::class, RecordTicketEvent::class);
        $this->app->bind(BaseFilamentLogoutController::class, FilamentLogoutController::class);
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
