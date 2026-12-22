<?php

namespace App\Http\Controllers\CustomerAuth;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerAuth\RegisterCustomerRequest;
use App\Models\Customer;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class RegisteredCustomerController extends Controller
{
    public function create(): View
    {
        return view('customer-auth.register');
    }

    public function store(RegisterCustomerRequest $request): RedirectResponse
    {
        $customer = Customer::query()->create([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'password' => $request->string('password')->toString(),
        ]);

        event(new Registered($customer));

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect(route('verification.notice', absolute: false));
    }
}
