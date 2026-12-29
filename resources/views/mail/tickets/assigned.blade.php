<x-mail::message>
# Ticket #{{ $ticket->id }} Assigned to You

Hello {{ $assignee->name }},

@if ($actor !== null)
Ticket **#{{ $ticket->id }}: {{ $ticket->subject }}** has been assigned to you by **{{ $actor->name }}**.
@else
Ticket **#{{ $ticket->id }}: {{ $ticket->subject }}** has been assigned to you.
@endif

- **Status:** {{ $ticket->status->label() }}
- **Priority:** {{ $ticket->priority->label() }}
- **Requester:** {{ $ticket->requester_name }} ({{ $ticket->requester_email }})

<x-mail::button :url="$staffUrl">
Open Ticket in Admin Panel
</x-mail::button>

Thanks,  
{{ config('app.name') }}
</x-mail::message>
