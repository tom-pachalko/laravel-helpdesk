<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GuardSessionLogout
{
    public static function logout(Request $request, string $guard): void
    {
        Auth::guard($guard)->logout();
        $request->session()->forget("password_hash_{$guard}");

        $otherGuard = $guard === 'web' ? 'customer' : 'web';

        if (Auth::guard($otherGuard)->check()) {
            $request->session()->regenerate(true);

            return;
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
