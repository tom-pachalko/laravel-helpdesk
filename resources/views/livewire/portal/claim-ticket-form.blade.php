<form wire:submit="claim" class="space-y-3 rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200">
    <div>
        <h2 class="text-sm font-semibold text-slate-900">Claim a guest ticket</h2>
        <p class="mt-1 text-xs text-slate-500">
            Submitted a ticket before creating your account? Enter its tracking code to add it to your account.
            The ticket must have been submitted with your account email.
        </p>
    </div>

    <div class="flex flex-wrap items-start gap-3">
        <div class="flex-1 min-w-[16rem]">
            <label for="trackingToken" class="sr-only">Tracking code</label>
            <input
                id="trackingToken"
                type="text"
                wire:model="trackingToken"
                required
                placeholder="Tracking code"
                class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm font-mono focus:border-slate-900 focus:outline-none"
            >
            @error('trackingToken')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button
            type="submit"
            wire:loading.attr="disabled"
            class="rounded-md bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
        >
            Claim ticket
        </button>
    </div>
</form>
