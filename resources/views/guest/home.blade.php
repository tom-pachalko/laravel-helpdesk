@extends('layouts.guest-portal')

@section('title', 'Submit a support ticket — ' . config('app.name', 'Laravel Helpdesk'))

@section('content')
    <div class="mx-auto max-w-2xl">
        <div class="mb-6">
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Submit a support ticket</h1>
            <p class="mt-1 text-sm text-slate-600">
                No account required. You will receive a tracking code and a private link to follow your request.
            </p>
        </div>

        <div class="rounded-lg bg-white p-6 sm:p-8 shadow-sm ring-1 ring-slate-200">
            <livewire:guest.submit-ticket-form />
        </div>
    </div>
@endsection
