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
    <body class="min-h-screen bg-slate-50 text-slate-900 antialiased flex flex-col">
        <header class="bg-white border-b border-slate-200">
            <div class="mx-auto max-w-4xl px-6 py-4 flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-6">
                    <a href="{{ url('/') }}" class="text-lg font-semibold tracking-tight text-slate-900">
                        {{ config('app.name', 'Laravel Helpdesk') }}
                    </a>

                    <nav class="flex items-center gap-4 text-sm text-slate-600">
                        <a href="{{ url('/') }}" class="hover:text-slate-900">Submit a Ticket</a>
                        @if (Route::has('tickets.track.lookup'))
                            <a href="{{ route('tickets.track.lookup') }}" class="hover:text-slate-900">Track Ticket</a>
                        @endif
                    </nav>
                </div>

                <nav class="flex items-center gap-3 text-sm">
                    @auth('customer')
                        <a
                            href="{{ route('portal.home') }}"
                            class="rounded-md border border-slate-300 bg-white px-3.5 py-1.5 font-medium text-slate-800 hover:bg-slate-50"
                        >
                            Customer Portal
                        </a>
                    @else
                        @if (Route::has('login'))
                            <a href="{{ route('login') }}" class="px-3 py-1.5 font-medium text-slate-700 hover:text-slate-900">
                                Log in
                            </a>
                        @endif
                        @if (Route::has('register'))
                            <a
                                href="{{ route('register') }}"
                                class="rounded-md bg-slate-900 px-3.5 py-1.5 font-medium text-white hover:bg-slate-800"
                            >
                                Register
                            </a>
                        @endif
                    @endauth
                </nav>
            </div>
        </header>

        <main class="flex-1 mx-auto w-full max-w-4xl px-6 py-10">
            @yield('content')
        </main>
    </body>
</html>
