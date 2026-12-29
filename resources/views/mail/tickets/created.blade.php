<x-mail::message>
# Request Received

Hello {{ $ticket->customer?->name ?? $ticket->requester_name }},

We have received your support request **#{{ $ticket->id }}: {{ $ticket->subject }}**.

- **Status:** {{ $ticket->status->label() }}
@if ($link->trackingCode !== null)
- **Tracking code:** `{{ $link->trackingCode }}`
@endif

<x-mail::button :url="$link->url">
{{ $link->label }}
</x-mail::button>

@if ($link->trackingCode !== null)
Once claimed into a customer account, this guest tracking link expires and the ticket will be available in your [Customer Portal]({{ route('portal.home') }}).
@endif

Thanks,  
{{ config('app.name') }}
</x-mail::message>
