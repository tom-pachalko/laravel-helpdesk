<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', 'My Tickets — '.config('app.name', 'Laravel Helpdesk'))</title>

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="min-h-screen bg-slate-50 text-slate-900 antialiased flex flex-col">
        @php($portalCustomer = auth('customer')->user())
        <header class="bg-white border-b border-slate-200">
            <div class="mx-auto max-w-4xl px-6 py-4 flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-6">
                    <a href="{{ route('portal.home') }}" class="text-lg font-semibold tracking-tight text-slate-900">
                        {{ config('app.name', 'Laravel Helpdesk') }}
                    </a>

                    <nav class="flex items-center gap-4 text-sm text-slate-600">
                        <a href="{{ route('portal.home') }}" class="hover:text-slate-900">My Tickets</a>
                        @if (Route::has('portal.tickets.create'))
                            <a href="{{ route('portal.tickets.create') }}" class="hover:text-slate-900">New Ticket</a>
                        @endif
                    </nav>
                </div>

                <div class="flex items-center gap-4 text-sm">
                    @if ($portalCustomer !== null)
                        <span class="text-slate-600">
                            <span class="font-medium text-slate-900">{{ $portalCustomer->name }}</span>
                            ({{ $portalCustomer->email }})
                        </span>
                    @endif

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button
                            type="submit"
                            class="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                        >
                            Log out
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <main class="flex-1 mx-auto w-full max-w-4xl px-6 py-10">
            @if (session('status'))
                <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                    {{ session('status') }}
                </div>
            @endif

            @yield('content')
        </main>
    </body>
</html>
