<div class="space-y-6">
    <div class="rounded-lg bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">{{ $ticket->subject }}</h1>
                <p class="mt-1 text-xs text-slate-500">Opened {{ $ticket->created_at?->format('M j, Y H:i') }}</p>
            </div>

            <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-800 ring-1 ring-inset ring-slate-300">
                {{ $ticket->status->label() }}
            </span>
        </div>
    </div>

    <section class="space-y-4">
        <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">Conversation</h2>

        @forelse ($messages as $message)
            <article wire:key="message-{{ $message->id }}" class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200">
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
                    <ul class="mt-3 flex flex-wrap gap-2">
                        @foreach ($message->attachments as $attachment)
                            <li wire:key="attachment-{{ $attachment->id }}">
                                <a
                                    href="{{ route('portal.attachments.download', $attachment) }}"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100"
                                >
                                    <span>{{ $attachment->original_name }}</span>
                                    <span class="text-slate-400">({{ \App\Support\AttachmentUploadRules::formatBytes($attachment->size) }})</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @empty
            <p class="text-sm text-slate-500">No messages yet.</p>
        @endforelse
    </section>

    <form wire:submit="submitReply" class="space-y-3 rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200">
        <label for="body" class="block text-sm font-medium text-slate-700">Your reply</label>
        <textarea
            id="body"
            rows="4"
            wire:model="body"
            required
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
        ></textarea>
        @error('body')
            <p class="text-xs text-red-600">{{ $message }}</p>
        @enderror

        <div>
            <label for="reply-attachments" class="block text-sm font-medium text-slate-700 mb-1">Attachments (optional)</label>
            <input
                id="reply-attachments"
                type="file"
                wire:model="attachments"
                multiple
                class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border file:border-slate-300 file:bg-slate-50 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-100"
            >
            <p class="mt-1 text-xs text-slate-500">
                Up to 5 files (max 10 MB each): JPG, PNG, WebP, GIF, PDF, TXT, LOG, CSV, ZIP.
            </p>
            @error('attachments')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
            @error('attachments.*')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button
            type="submit"
            wire:loading.attr="disabled"
            class="rounded-md bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
        >
            Send reply
        </button>
    </form>
</div>
