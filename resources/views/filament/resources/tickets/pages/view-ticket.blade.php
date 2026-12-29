<x-filament-panels::page>
    {{ $this->infolist }}

    <x-filament::section heading="Conversation">
        <div class="space-y-4">
            @php($ticket = $this->ticketRecord())
            @forelse ($this->ticketMessages() as $message)
                <article
                    wire:key="staff-message-{{ $message->id }}"
                    @class([
                        'rounded-xl border p-4 space-y-2',
                        'border-amber-300 bg-amber-50/70 dark:border-amber-500/40 dark:bg-amber-950/30' => $message->is_internal,
                        'border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900' => ! $message->is_internal,
                    ])
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <div class="flex items-center gap-2 font-medium text-gray-950 dark:text-white">
                            @if ($message->user !== null)
                                <span>{{ $message->user->name }}</span>
                                @if ($message->is_internal)
                                    <x-filament::badge color="warning">Internal note</x-filament::badge>
                                @else
                                    <x-filament::badge color="info">Support</x-filament::badge>
                                @endif
                            @elseif ($message->customer !== null)
                                <span>{{ $message->customer->name }}</span>
                                <x-filament::badge color="gray">Customer</x-filament::badge>
                            @else
                                <span>{{ $ticket->requester_name }}</span>
                                <x-filament::badge color="gray">Guest</x-filament::badge>
                            @endif
                        </div>

                        <time class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $message->created_at?->format('M j, Y H:i') }}
                        </time>
                    </div>

                    <p class="text-sm text-gray-700 dark:text-gray-200 whitespace-pre-line">{{ $message->body }}</p>

                    @if ($message->attachments->isNotEmpty())
                        <ul class="pt-1 flex flex-wrap gap-2">
                            @foreach ($message->attachments as $attachment)
                                <li wire:key="staff-attachment-{{ $attachment->id }}">
                                    <a
                                        href="{{ route('staff.attachments.download', $attachment) }}"
                                        class="inline-flex items-center gap-1.5 rounded-md border border-gray-200 bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-white/10 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10"
                                    >
                                        <span>{{ $attachment->original_name }}</span>
                                        <span class="text-gray-400">({{ \App\Support\AttachmentUploadRules::formatBytes($attachment->size) }})</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @empty
                <p class="text-sm text-gray-500 dark:text-gray-400">No messages yet.</p>
            @endforelse
        </div>
    </x-filament::section>

    <form wire:submit="submitMessage" class="space-y-4">
        {{ $this->replyForm }}

        <div>
            <x-filament::button type="submit">
                Send message
            </x-filament::button>
        </div>
    </form>

    <x-filament::section heading="Activity">
        <ul class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse ($this->ticketEvents() as $event)
                <li
                    wire:key="ticket-event-{{ $event->id }}"
                    class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm first:pt-0 last:pb-0"
                >
                    <div class="space-x-1.5">
                        <span class="font-medium text-gray-950 dark:text-white">{{ $event->summary() }}</span>
                        <span class="text-gray-500 dark:text-gray-400">by {{ $event->actorLabel() }}</span>
                    </div>

                    <time class="text-xs text-gray-500 dark:text-gray-400">
                        {{ $event->created_at?->format('M j, Y H:i') }}
                    </time>
                </li>
            @empty
                <li class="text-sm text-gray-500 dark:text-gray-400">No activity recorded yet.</li>
            @endforelse
        </ul>
    </x-filament::section>
</x-filament-panels::page>
