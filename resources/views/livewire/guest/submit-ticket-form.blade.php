<form wire:submit="submit" class="space-y-4">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="requesterName" class="block text-sm font-medium text-slate-700 mb-1">Your name</label>
            <input
                id="requesterName"
                type="text"
                wire:model="requesterName"
                required
                autocomplete="name"
                class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
            >
            @error('requesterName')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>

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
    </div>

    <div>
        <label for="subject" class="block text-sm font-medium text-slate-700 mb-1">Subject</label>
        <input
            id="subject"
            type="text"
            wire:model="subject"
            required
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
        >
        @error('subject')
            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="body" class="block text-sm font-medium text-slate-700 mb-1">How can we help?</label>
        <textarea
            id="body"
            rows="5"
            wire:model="body"
            required
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
        ></textarea>
        @error('body')
            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div class="pt-2">
        <button
            type="submit"
            wire:loading.attr="disabled"
            class="rounded-md bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
        >
            Submit ticket
        </button>
    </div>
</form>
