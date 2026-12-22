@extends('layouts.customer-auth')

@section('title', 'Forgot your password — ' . config('app.name', 'Laravel Helpdesk'))

@section('content')
    <h1 class="text-lg font-semibold text-slate-900 mb-1">Forgot your password</h1>
    <p class="text-sm text-slate-600 mb-6">
        Enter your email address and we will send you a password reset link.
    </p>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-slate-700 mb-1">Email</label>
            <input
                id="email"
                type="email"
                name="email"
                value="{{ is_string(old('email')) ? old('email') : '' }}"
                required
                autofocus
                autocomplete="username"
                class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
            >
            @error('email')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button
            type="submit"
            class="w-full rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
        >
            Email password reset link
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-600">
        <a href="{{ route('login') }}" class="font-medium text-slate-900 underline">Back to log in</a>
    </p>
@endsection
