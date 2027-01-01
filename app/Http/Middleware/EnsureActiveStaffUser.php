<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\GuardSessionLogout;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveStaffUser implements AuthenticatesRequests
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof User && ! $user->is_active) {
            GuardSessionLogout::logout($request, 'web');

            return redirect()->to(Filament::getLoginUrl());
        }

        return $next($request);
    }
}
