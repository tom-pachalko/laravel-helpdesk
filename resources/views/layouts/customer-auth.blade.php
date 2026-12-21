<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', config('app.name', 'Laravel Helpdesk'))</title>

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="min-h-screen bg-slate-50 text-slate-900 antialiased flex flex-col justify-center items-center p-6">
        <div class="w-full max-w-md">
            <div class="mb-6 text-center">
                <a href="{{ url('/') }}" class="text-xl font-semibold tracking-tight text-slate-900">
                    {{ config('app.name', 'Laravel Helpdesk') }}
                </a>
            </div>

            <div class="bg-white shadow-sm ring-1 ring-slate-200 rounded-lg p-6 sm:p-8">
                @if (session('status'))
                    <div class="mb-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800 border border-emerald-200">
                        {{ session('status') === 'verification-link-sent' ? 'A new verification link has been sent to your email address.' : session('status') }}
                    </div>
                @endif

                @yield('content')
            </div>
        </div>
    </body>
</html>
