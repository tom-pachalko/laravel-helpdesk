@extends('layouts.customer-auth')

@section('title', 'Customer Portal — ' . config('app.name', 'Laravel Helpdesk'))

@section('content')
    <h1 class="text-lg font-semibold text-slate-900 mb-1">Customer Portal</h1>
    <p class="text-sm text-slate-600 mb-6">
        Signed in as <span class="font-medium text-slate-900">{{ auth('customer')->user()?->name }}</span>
        ({{ auth('customer')->user()?->email }}).
    </p>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button
            type="submit"
            class="w-full rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
        >
            Log out
        </button>
    </form>
@endsection
