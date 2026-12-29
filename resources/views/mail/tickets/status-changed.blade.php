<x-mail::message>
# Ticket #{{ $ticket->id }} Status Updated

Hello {{ $ticket->customer?->name ?? $ticket->requester_name }},

Your ticket **{{ $ticket->subject }}** changed status from **{{ $fromStatus->label() }}** to **{{ $toStatus->label() }}**.

<x-mail::button :url="$link->url">
{{ $link->label }}
</x-mail::button>

@if ($ticket->customer_id !== null)
If you need further assistance, you can reply directly in the Customer Portal to reopen the conversation.
@elseif ($link->trackingCode !== null)
Once claimed into a customer account, this guest tracking link expires and the ticket will be available in your [Customer Portal]({{ route('portal.home') }}).
@endif

Thanks,  
{{ config('app.name') }}
</x-mail::message>
