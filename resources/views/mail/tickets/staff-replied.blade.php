<x-mail::message>
# New Reply on Ticket #{{ $ticket->id }}

Hello {{ $ticket->customer?->name ?? $ticket->requester_name }},

**{{ $staff->name }}** posted a reply to **{{ $ticket->subject }}**:

<x-mail::panel>
{{ $message->body }}
</x-mail::panel>

@if ($attachmentsCount > 0)
This reply includes {{ $attachmentsCount }} {{ $attachmentsCount === 1 ? 'attachment' : 'attachments' }}.
@endif

@if ($previousStatus !== $currentStatus)
Ticket status updated from **{{ $previousStatus->label() }}** to **{{ $currentStatus->label() }}**.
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
