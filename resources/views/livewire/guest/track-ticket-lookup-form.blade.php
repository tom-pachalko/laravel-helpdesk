<form wire:submit="lookup" class="space-y-4">
    <div>
        <label for="requesterEmail" class="block text-sm font-medium text-slate-700 mb-1">Email address</label>
        <input
            id="requesterEmail"
            type="email"
            wire:model="requesterEmail"
            required
            autocomplete="email"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
        >
        @error('requesterEmail')
            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="trackingToken" class="block text-sm font-medium text-slate-700 mb-1">Tracking code</label>
        <input
            id="trackingToken"
            type="text"
            wire:model="trackingToken"
            required
            placeholder="e.g. 550e8400-e29b-41d4-a716-446655440000"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm font-mono focus:border-slate-900 focus:outline-none"
        >
        @error('trackingToken')
            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div class="pt-2">
        <button
            type="submit"
            wire:loading.attr="disabled"
            class="w-full rounded-md bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
        >
            Check ticket status
        </button>
    </div>
</form>
