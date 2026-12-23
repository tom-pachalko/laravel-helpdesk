@extends('layouts.customer-portal')

@section('title', 'My Tickets — '.config('app.name', 'Laravel Helpdesk'))

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-xl font-semibold text-slate-900">My Tickets</h1>

            @if (Route::has('portal.tickets.create'))
                <a
                    href="{{ route('portal.tickets.create') }}"
                    class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    New Ticket
                </a>
            @endif
        </div>

        <livewire:portal.customer-tickets-list />

        <livewire:portal.claim-ticket-form />
    </div>
@endsection
