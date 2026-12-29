<?php

namespace App\Listeners;

use App\Enums\StatusTransitionSource;
use App\Enums\TicketStatus;
use App\Events\TicketStatusChanged;
use App\Mail\TicketStatusChangedMail;
use Illuminate\Support\Facades\Mail;

class SendTicketStatusChangedMail
{
    public function handle(TicketStatusChanged $event): void
    {
        if ($event->source !== StatusTransitionSource::Standalone) {
            return;
        }

        if (! in_array($event->to, [TicketStatus::Resolved, TicketStatus::Closed], true)) {
            return;
        }

        $ticket = $event->ticket;
        $ticket->loadMissing('customer');

        $recipient = $ticket->customer !== null
            ? $ticket->customer->email
            : $ticket->requester_email;

        Mail::to($recipient)->queue(new TicketStatusChangedMail(
            ticket: $ticket,
            fromStatus: $event->from,
            toStatus: $event->to,
        ));
    }
}
