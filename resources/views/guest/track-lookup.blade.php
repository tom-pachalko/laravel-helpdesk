@extends('layouts.guest-portal')

@section('title', 'Track your ticket — ' . config('app.name', 'Laravel Helpdesk'))

@section('content')
    <div class="mx-auto max-w-lg">
        <div class="mb-6">
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Track your ticket</h1>
            <p class="mt-1 text-sm text-slate-600">
                Enter the email address and tracking code from your submission confirmation.
            </p>
        </div>

        <div class="rounded-lg bg-white p-6 sm:p-8 shadow-sm ring-1 ring-slate-200">
            <livewire:guest.track-ticket-lookup-form />
        </div>
    </div>
@endsection
