@extends('layouts.customer-portal')

@section('title', 'New Ticket — '.config('app.name', 'Laravel Helpdesk'))

@section('content')
    <div class="space-y-6">
        <a href="{{ route('portal.home') }}" class="text-sm text-slate-600 hover:text-slate-900">&larr; Back to my tickets</a>

        <div class="rounded-lg bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h1 class="text-xl font-semibold text-slate-900 mb-4">Create a new ticket</h1>

            <livewire:portal.create-ticket-form />
        </div>
    </div>
@endsection
