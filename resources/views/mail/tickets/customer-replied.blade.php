<x-mail::message>
# Customer Reply on Ticket #{{ $ticket->id }}

**{{ $customer->name }}** replied to **#{{ $ticket->id }}: {{ $ticket->subject }}** (current status: **{{ $ticket->status->label() }}**):

<x-mail::panel>
{{ $message->body }}
</x-mail::panel>

@if ($attachmentsCount > 0)
This reply includes {{ $attachmentsCount }} {{ $attachmentsCount === 1 ? 'attachment' : 'attachments' }}.
@endif

<x-mail::button :url="$staffUrl">
View Ticket in Admin Panel
</x-mail::button>

Thanks,  
{{ config('app.name') }}
</x-mail::message>
