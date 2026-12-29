@extends('layouts.guest-portal')

@section('title', $ticket->subject . ' — ' . config('app.name', 'Laravel Helpdesk'))

@section('content')
    <div class="space-y-6">
        @if (session('created_tracking_token') === $ticket->tracking_token)
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                <p class="font-semibold mb-1">Your ticket has been submitted.</p>
                <p>
                    Save your tracking code
                    <code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs border border-emerald-200">{{ $ticket->tracking_token }}</code>
                    or bookmark this signed page link to check status updates later.
                </p>
            </div>
        @endif

        <div class="rounded-lg bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-4">
                <div>
                    <h1 class="text-xl font-semibold text-slate-900">{{ $ticket->subject }}</h1>
                    <p class="mt-1 text-xs text-slate-500">
                        Submitted by <span class="font-medium text-slate-700">{{ $ticket->requester_name }}</span>
                        · {{ $ticket->created_at?->format('M j, Y H:i') }}
                    </p>
                </div>

                <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-800 ring-1 ring-inset ring-slate-300">
                    {{ $ticket->status->label() }}
                </span>
            </div>

            <div class="mt-4 text-xs text-slate-500">
                Tracking code: <code class="font-mono text-slate-700">{{ $ticket->tracking_token }}</code>
            </div>
        </div>

        <section class="space-y-4">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">Conversation</h2>

            @forelse ($messages as $message)
                <article class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <div class="flex items-center gap-2 text-sm font-medium text-slate-900">
                            @if ($message->user !== null)
                                <span>{{ $message->user->name }}</span>
                                <span class="rounded bg-slate-900 px-2 py-0.5 text-xs font-medium text-white">Support</span>
                            @elseif ($message->customer !== null)
                                <span>{{ $message->customer->name }}</span>
                            @else
                                <span>{{ $ticket->requester_name }}</span>
                            @endif
                        </div>

                        <time class="text-xs text-slate-500">{{ $message->created_at?->format('M j, Y H:i') }}</time>
                    </div>

                    <p class="text-sm text-slate-700 whitespace-pre-line">{{ $message->body }}</p>

                    @if ($message->attachments->isNotEmpty())
                        <div class="mt-3 space-y-1.5">
                            <ul class="flex flex-wrap gap-2">
                                @foreach ($message->attachments as $attachment)
                                    <li class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700">
                                        <span>{{ $attachment->original_name }}</span>
                                        <span class="text-slate-400">({{ \App\Support\AttachmentUploadRules::formatBytes($attachment->size) }})</span>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="text-xs text-slate-500">Sign in and claim this ticket to download or upload attachments.</p>
                        </div>
                    @endif
                </article>
            @empty
                <p class="text-sm text-slate-500">No messages yet.</p>
            @endforelse
        </section>

        <div class="rounded-lg border border-slate-200 bg-slate-100 p-5 text-sm text-slate-700 flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="font-medium text-slate-900">Guest tracking is read-only</p>
                <p class="text-slate-600">Sign in or create a verified customer account to reply and manage all your tickets in one place.</p>
            </div>

            <div class="flex items-center gap-3">
                @if ($canClaim ?? false)
                    <form method="POST" action="{{ route('portal.tickets.claim') }}">
                        @csrf
                        <input type="hidden" name="tracking_token" value="{{ $ticket->tracking_token }}">
                        <button
                            type="submit"
                            class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            Claim ticket to my account &amp; reply
                        </button>
                    </form>
                @endif

                @auth('customer')
                    <a
                        href="{{ route('portal.home') }}"
                        class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Customer Portal
                    </a>
                @else
                    <a
                        href="{{ route('login') }}"
                        class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50"
                    >
                        Log in
                    </a>
                    <a
                        href="{{ route('register') }}"
                        class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Register
                    </a>
                @endauth
            </div>
        </div>
    </div>
@endsection
