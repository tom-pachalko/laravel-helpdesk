<form wire:submit="submit" class="space-y-4">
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
            rows="6"
            wire:model="body"
            required
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
        ></textarea>
        @error('body')
            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="attachments" class="block text-sm font-medium text-slate-700 mb-1">Attachments (optional)</label>
        <input
            id="attachments"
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

    <div class="pt-2">
        <button
            type="submit"
            wire:loading.attr="disabled"
            class="rounded-md bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
        >
            Create ticket
        </button>
    </div>
</form>
