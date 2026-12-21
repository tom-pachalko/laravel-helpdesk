<?php

namespace App\Http\Controllers\CustomerAuth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): RedirectResponse|View
    {
        $customer = $request->user('customer');

        if ($customer instanceof Customer && $customer->hasVerifiedEmail()) {
            return redirect()->intended(route('portal.home', absolute: false));
        }

        return view('customer-auth.verify-email');
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->intended(route('portal.home', absolute: false).'?verified=1');
    }

    public function resend(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');

        if ($customer instanceof Customer && $customer->hasVerifiedEmail()) {
            return redirect()->intended(route('portal.home', absolute: false));
        }

        if ($customer instanceof Customer) {
            $customer->sendEmailVerificationNotification();
        }

        return back()->with('status', 'verification-link-sent');
    }
}
