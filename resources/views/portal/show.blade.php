@extends('layouts.customer-portal')

@section('title', $ticket->subject.' — '.config('app.name', 'Laravel Helpdesk'))

@section('content')
    <div class="space-y-6">
        <a href="{{ route('portal.home') }}" class="text-sm text-slate-600 hover:text-slate-900">&larr; Back to my tickets</a>

        <livewire:portal.ticket-thread :ticket="$ticket" />
    </div>
@endsection
