<?php

namespace App\Http\Controllers\CustomerAuth;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerAuth\LoginCustomerRequest;
use App\Support\GuardSessionLogout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('customer-auth.login');
    }

    public function store(LoginCustomerRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        return redirect()->intended(route('portal.home', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        GuardSessionLogout::logout($request, 'customer');

        return redirect('/');
    }
}
