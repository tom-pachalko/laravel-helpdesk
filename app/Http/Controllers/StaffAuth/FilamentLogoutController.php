<?php

namespace App\Http\Controllers\StaffAuth;

use App\Support\GuardSessionLogout;
use Filament\Auth\Http\Controllers\LogoutController as BaseLogoutController;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Facades\Filament;

class FilamentLogoutController extends BaseLogoutController
{
    public function __invoke(): LogoutResponse
    {
        GuardSessionLogout::logout(request(), Filament::getAuthGuard());

        return app(LogoutResponse::class);
    }
}
