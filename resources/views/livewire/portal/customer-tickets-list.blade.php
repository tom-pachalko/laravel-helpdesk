<div class="space-y-4">
    <div class="flex flex-wrap gap-2 text-sm">
        @foreach (['all' => 'All', 'open' => 'Open', 'closed' => 'Resolved & Closed'] as $filter => $label)
            <button
                type="button"
                wire:click="setStatusFilter('{{ $filter }}')"
                @class([
                    'rounded-full px-3.5 py-1.5 font-medium ring-1 ring-inset',
                    'bg-slate-900 text-white ring-slate-900' => $statusFilter === $filter,
                    'bg-white text-slate-700 ring-slate-300 hover:bg-slate-50' => $statusFilter !== $filter,
                ])
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="divide-y divide-slate-200 rounded-lg bg-white shadow-sm ring-1 ring-slate-200">
        @forelse ($tickets as $ticket)
            <a
                wire:key="ticket-{{ $ticket->id }}"
                href="{{ route('portal.tickets.show', $ticket) }}"
                class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-slate-50"
            >
                <div>
                    <p class="text-sm font-medium text-slate-900">{{ $ticket->subject }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">Updated {{ $ticket->updated_at?->diffForHumans() }}</p>
                </div>

                <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-800 ring-1 ring-inset ring-slate-300">
                    {{ $ticket->status->label() }}
                </span>
            </a>
        @empty
            <p class="p-6 text-sm text-slate-500">No tickets found.</p>
        @endforelse
    </div>

    <div>{{ $tickets->links() }}</div>
</div>
